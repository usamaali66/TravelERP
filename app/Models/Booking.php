<?php

namespace App\Models;

use App\Enums\BookingStage;
use App\Enums\PaymentType;
use App\Enums\StopoverType;
use App\Support\Money;
use App\Support\Settings;
use App\Traits\Auditable;
use App\Traits\VisibleToUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Booking extends BaseModel
{
    use Auditable, HasFactory, SoftDeletes, VisibleToUser;

    public const SCOPE_FEATURE = 'booking';

    public const OWNER_COLUMN = 'created_by';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'departure_date' => 'date',
            'return_date' => 'date',
            'due_date' => 'date',
            'issued_at' => 'datetime',
            'cleared_at' => 'datetime',
            'passengers_count' => 'integer',
            'invoice_seq' => 'integer',
            'supplier_cost_amount' => 'decimal:2',
            'exchange_rate_used' => 'decimal:8',
            'exchange_rate_overridden' => 'boolean',
            'supplier_cost_gbp' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'card_charges_total' => 'decimal:2',
            'profit' => 'decimal:2',
            'received_total' => 'decimal:2',
            'remaining' => 'decimal:2',
            'stage' => BookingStage::class,
            'payment_type' => PaymentType::class,
            'stopover_type' => StopoverType::class,
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Airline, $this> */
    public function airline(): BelongsTo
    {
        return $this->belongsTo(Airline::class);
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function duplicatedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicated_from_id')->withTrashed();
    }

    /** @return HasMany<Booking, $this> */
    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'duplicated_from_id');
    }

    /** @return HasMany<BookingPassenger, $this> */
    public function passengers(): HasMany
    {
        return $this->hasMany(BookingPassenger::class)->orderBy('position');
    }

    /** @return HasMany<BookingPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->orderBy('paid_at')->orderBy('id');
    }

    /** @return HasMany<BookingNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(BookingNote::class)->latest();
    }

    /**
     * The newest note, shown with its author and date on the booking list.
     *
     * @return HasOne<BookingNote, $this>
     */
    public function latestNote(): HasOne
    {
        return $this->hasOne(BookingNote::class)->latestOfMany();
    }

    /** @return HasMany<BookingStageLog, $this> */
    public function stageLogs(): HasMany
    {
        return $this->hasMany(BookingStageLog::class)->orderBy('id');
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** @return HasMany<BookingDraft, $this> */
    public function drafts(): HasMany
    {
        return $this->hasMany(BookingDraft::class);
    }

    /** @return HasMany<FollowUp, $this> */
    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    /** @return HasMany<ReminderLog, $this> */
    public function reminderLogs(): HasMany
    {
        return $this->hasMany(ReminderLog::class);
    }

    /**
     * Issued and Clear bookings are locked (core form read-only) except for the Creator.
     */
    public function isLocked(): bool
    {
        return $this->stage->isLocked();
    }

    public function isOverdue(): bool
    {
        return $this->payment_type === PaymentType::Partial
            && Money::isPositive($this->remaining)
            && $this->due_date !== null
            && $this->due_date->toDateString() <= Carbon::today(Settings::timezone())->toDateString();
    }

    /** @return BelongsToMany<SupplierPayment, $this> */
    public function supplierPayments(): BelongsToMany
    {
        return $this->belongsToMany(SupplierPayment::class, 'supplier_payment_booking');
    }

    public function route(): string
    {
        return $this->departure_airport.' → '.$this->destination;
    }

    public function customerLabel(): string
    {
        return trim($this->customer_name);
    }

    public function auditLabel(): string
    {
        return (string) $this->invoice_no;
    }

    public function auditBookingId(): ?int
    {
        return $this->getKey();
    }

    /**
     * Bookings departing inside the flight-reminder window (settings: 1 to 3 days), not Clear.
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeInReminderWindow(Builder $query): void
    {
        $today = Carbon::today(Settings::timezone());

        $query->where('stage', '!=', BookingStage::Clear->value)
            ->whereDate('departure_date', '>=', $today->copy()->addDays(Settings::int('reminder_min_days', 1))->toDateString())
            ->whereDate('departure_date', '<=', $today->copy()->addDays(Settings::int('reminder_max_days', 3))->toDateString());
    }

    /**
     * Files whose profit has been earned: Issued, and Clear (the same file after its commission was given).
     * Profit and sales count these by issued_at; the bookings count (every stage) goes by created_at.
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeIssuedOrClear(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('stage'), [BookingStage::Issued->value, BookingStage::Clear->value]);
    }

    /**
     * Partial bookings with money still to collect and a date to collect it by.
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeAwaitingPayment(Builder $query): void
    {
        $query->where('payment_type', PaymentType::Partial->value)
            ->where('remaining', '>', 0)
            ->whereNotNull('due_date');
    }

    /**
     * Money still to collect whose due date has arrived.
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->awaitingPayment()->whereDate('due_date', '<=', Carbon::today(Settings::timezone())->toDateString());
    }

    /**
     * Bookings created today in the company time zone.
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeCreatedToday(Builder $query): void
    {
        $start = Carbon::today(Settings::timezone());

        $query->whereBetween('bookings.created_at', [
            $start->copy()->utc(),
            $start->copy()->endOfDay()->utc(),
        ]);
    }

    /**
     * Invoice, customer, phone, e-mail, PNR, e-ticket number and airline segments text.
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        $query->where(function (Builder $inner) use ($like): void {
            $inner->where('invoice_no', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('pnr', 'like', $like)
                ->orWhere('airline_segments', 'like', $like)
                ->orWhereHas('passengers', fn (Builder $passengers) => $passengers->where('eticket_number', 'like', $like));
        });
    }
}
