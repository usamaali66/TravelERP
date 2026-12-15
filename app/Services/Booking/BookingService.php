<?php

namespace App\Services\Booking;

use App\Enums\BookingStage;
use App\Enums\InquiryStatus;
use App\Enums\PaymentType;
use App\Exceptions\OperationNotAllowed;
use App\Models\Booking;
use App\Models\Inquiry;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Services\Access\ScopeResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Currency\RateService;
use App\Services\Invoice\InvoiceNumberGenerator;
use App\Services\Notifications\DiscordAlerts;
use App\Services\Payment\PaymentService;
use App\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creating, editing, duplicating, moving and deleting bookings. Every figure is recomputed here
 * on the server; numbers typed in the browser are only a preview.
 */
class BookingService
{
    public const LOCKED_MESSAGE = 'This booking is Issued or Clear and can only be edited by the Creator.';

    public const INVALID_STAGE = 'Invalid booking stage transition';

    public const STAGE_LOCKED_MESSAGE = 'This booking has already been issued. Only your manager or the Admin can move it now.';

    /** Booking columns copied from the validated form. */
    private const FIELDS = [
        'supplier_id', 'airline_id', 'title', 'customer_name', 'phone', 'email', 'post_code', 'departure_airport',
        'destination', 'departure_date', 'return_date', 'flight_type', 'booking_class', 'stopover_type',
        'stopover_detail', 'pnr', 'vendor_locator', 'baggage', 'airline_segments', 'supplier_cost_amount',
        'supplier_cost_currency', 'payment_method', 'payment_type', 'due_date',
    ];

    private const PASSENGER_FIELDS = [
        'title', 'first_name', 'middle_name', 'surname', 'date_of_birth', 'fare', 'admin_fees', 'additional_taxes',
        'eticket_number', 'card_charges_deduction', 'payment_received_from_card',
    ];

    public function __construct(
        private readonly BookingCalculator $calculator,
        private readonly InvoiceNumberGenerator $invoices,
        private readonly RateService $rates,
        private readonly CustomerService $customers,
        private readonly PaymentService $payments,
        private readonly HtmlSanitizer $sanitizer,
        private readonly AuditLogger $audit,
        private readonly ScopeResolver $scopes,
        private readonly DiscordAlerts $discord,
    ) {}

    /**
     * Saves the booking, its passengers, the customer link and the first payment together, or nothing.
     *
     * @param  array<string, mixed>  $data  validated form data
     * @param  (callable(Booking): void)|null  $withinTransaction  extra work that must succeed with the booking (uploads)
     */
    public function create(array $data, User $user, ?callable $withinTransaction = null): Booking
    {
        $booking = DB::transaction(function () use ($data, $user, $withinTransaction): Booking {
            [$rate, $overridden] = $this->exchangeRate($data, $user, null);
            $received = Money::round($data['received_now'] ?? '0');
            $figures = $this->calculator->calculate($data['passengers'], $data['supplier_cost_amount'], $rate, $received);

            $this->checkPayment($data, $figures, true);

            $customer = $this->customers->findOrCreate($this->customerDetails($data), $data['customer_id'] ?? null);
            $invoice = $this->invoices->nextInvoice();

            $booking = Booking::query()->create([
                ...Arr::only($data, self::FIELDS),
                ...$this->figures($figures),
                'invoice_no' => $invoice['number'],
                'invoice_seq' => $invoice['seq'],
                'customer_id' => $customer->id,
                'created_by' => $user->id,
                'inquiry_id' => $data['inquiry_id'] ?? null,
                'passengers_count' => count($data['passengers']),
                'flight_details' => $this->sanitizer->clean($data['flight_details'] ?? null),
                'exchange_rate_used' => $rate,
                'exchange_rate_overridden' => $overridden,
                'exchange_rate_override_reason' => $overridden ? ($data['exchange_rate_override_reason'] ?? null) : null,
                'received_total' => '0.00',
                'remaining' => $figures['sale_price'],
                'stage' => BookingStage::Booking,
                'due_date' => ($data['payment_type'] ?? null) === PaymentType::Partial->value ? ($data['due_date'] ?? null) : null,
            ]);

            $this->savePassengers($booking, $data['passengers']);
            $booking->stageLogs()->create(['from_stage' => null, 'to_stage' => BookingStage::Booking, 'user_id' => $user->id]);

            if ($overridden) {
                $this->audit->record('rate_overridden', $booking, null, ['rate' => $rate, 'reason' => $booking->exchange_rate_override_reason]);
            }

            if (Money::isPositive($received)) {
                $this->payments->record($booking, [
                    'amount' => $received,
                    'currency' => 'GBP',
                    'paid_at' => company_today()->toDateString(),
                    'method' => $data['payment_method'],
                    'source' => $data['payment_source'],
                    'reference' => $data['payment_reference'] ?? null,
                ], $user, sendReceipt: false);
            }

            $this->convertInquiry($booking);

            if ($withinTransaction !== null) {
                $withinTransaction($booking);
            }

            return $booking;
        });

        // The receipt is queued only once everything is saved.
        $first = $booking->payments()->first();
        if ($first !== null) {
            $this->payments->sendReceipt($first);
        }
        $this->discord->newBooking($booking, $user);
        $this->announceDueDate($booking->fresh(), null);

        return $booking->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Booking $booking, array $data, User $user): Booking
    {
        if (! $this->canEditCore($booking, $user)) {
            throw new OperationNotAllowed(self::LOCKED_MESSAGE);
        }

        $previousDueDate = $booking->due_date?->toDateString();

        $updated = DB::transaction(function () use ($booking, $data, $user): Booking {
            $wasOverridden = (bool) $booking->exchange_rate_overridden;
            [$rate, $overridden] = $this->exchangeRate($data, $user, $booking);
            $figures = $this->calculator->calculate($data['passengers'], $data['supplier_cost_amount'], $rate, $booking->received_total);

            $this->checkPayment($data, $figures, false);

            $customer = $this->customers->findOrCreate($this->customerDetails($data), $data['customer_id'] ?? $booking->customer_id);

            $booking->update([
                ...Arr::only($data, self::FIELDS),
                ...$this->figures($figures),
                'remaining' => $figures['remaining'],
                'customer_id' => $customer->id,
                'passengers_count' => count($data['passengers']),
                'flight_details' => $this->sanitizer->clean($data['flight_details'] ?? null),
                'exchange_rate_used' => $rate,
                'exchange_rate_overridden' => $overridden,
                'exchange_rate_override_reason' => $overridden ? ($data['exchange_rate_override_reason'] ?? $booking->exchange_rate_override_reason) : null,
                'due_date' => ($data['payment_type'] ?? null) === PaymentType::Partial->value ? ($data['due_date'] ?? null) : null,
            ]);

            if ($overridden && ! $wasOverridden) {
                $this->audit->record('rate_overridden', $booking, null, ['rate' => $rate, 'reason' => $booking->exchange_rate_override_reason]);
            }

            // Edit replaces the passenger rows in the same transaction.
            $booking->passengers()->get()->each->delete();
            $this->savePassengers($booking, $data['passengers']);

            return $booking->fresh();
        });

        $this->announceDueDate($updated, $previousDueDate);

        return $updated;
    }

    /**
     * Tell the due-date channel when a balance gets a date to be paid by, or that date moves.
     */
    private function announceDueDate(Booking $booking, ?string $previous): void
    {
        $date = $booking->due_date?->toDateString();

        if ($date !== null && $date !== $previous && $booking->payment_type === PaymentType::Partial && Money::isPositive($booking->remaining)) {
            $this->discord->paymentDueDateSet($booking, moved: $previous !== null);
        }
    }

    /**
     * Copy a file: new invoice number, stage Booking, no payments, notes, documents, e-tickets or history.
     */
    public function duplicate(Booking $original, User $user): Booking
    {
        return DB::transaction(function () use ($original, $user): Booking {
            $rate = $this->rates->find($original->supplier_cost_currency) ?? (string) $original->exchange_rate_used;
            $passengers = $original->passengers->map(fn ($passenger) => [
                ...Arr::only($passenger->getAttributes(), self::PASSENGER_FIELDS),
                'eticket_number' => null,
            ])->all();
            $figures = $this->calculator->calculate($passengers, $original->supplier_cost_amount, $rate, '0');
            $invoice = $this->invoices->nextInvoice();

            $copy = $original->replicate([
                'invoice_no', 'invoice_seq', 'created_by', 'stage', 'issued_at', 'cleared_at', 'received_total',
                'remaining', 'due_date', 'inquiry_id', 'duplicated_from_id', 'exchange_rate_overridden',
                'exchange_rate_override_reason', 'deleted_at',
            ]);
            $copy->fill([
                ...$this->figures($figures),
                'invoice_no' => $invoice['number'],
                'invoice_seq' => $invoice['seq'],
                'created_by' => $user->id,
                'duplicated_from_id' => $original->id,
                'stage' => BookingStage::Booking,
                'exchange_rate_used' => $rate,
                'exchange_rate_overridden' => false,
                'received_total' => '0.00',
                'remaining' => $figures['sale_price'],
                'payment_type' => PaymentType::Partial,
                'due_date' => null,
            ])->save();

            $this->savePassengers($copy, $passengers);
            $copy->stageLogs()->create(['from_stage' => null, 'to_stage' => BookingStage::Booking, 'user_id' => $user->id]);

            $this->audit->record('duplicated', $copy, ['source' => $original->invoice_no], ['copy' => $copy->invoice_no],
                label: $copy->invoice_no.' (from '.$original->invoice_no.')');

            return $copy;
        });
    }

    /**
     * The moves this user may make. The Admin, managers and team leaders run the stages of the files they can see,
     * forwards and back. Someone who only works their own files (an agent) can issue a booking and nothing after that.
     *
     * @return list<BookingStage>
     */
    public function stageMoves(Booking $booking, User $user): array
    {
        if (! $user->isCreator() && ! $user->scopeFor('booking')->reachesOthers() && $booking->stage !== BookingStage::Booking) {
            return [];
        }

        return $booking->stage->allowedMoves();
    }

    /**
     * booking → issued → clear, and "move back" (clear → issued, issued/clear → booking). Nothing else.
     */
    public function moveStage(Booking $booking, BookingStage $target, User $user): Booking
    {
        $from = $booking->stage;

        if (! $from->canMoveTo($target)) {
            throw ValidationException::withMessages(['stage' => self::INVALID_STAGE]);
        }
        if (! in_array($target, $this->stageMoves($booking, $user), true)) {
            throw new OperationNotAllowed(self::STAGE_LOCKED_MESSAGE);
        }

        return DB::transaction(function () use ($booking, $from, $target, $user): Booking {
            $booking->forceFill([
                'stage' => $target,
                // Clear only records that the commission was given: the issue date stays, so the profit keeps counting in the
                // month the file was issued (also when it is moved back from Clear). Back in Booking there is no issue date.
                'issued_at' => match (true) {
                    $target === BookingStage::Booking => null,
                    $from === BookingStage::Booking => now(),
                    default => $booking->issued_at ?? now(),
                },
                'cleared_at' => $target === BookingStage::Clear ? now() : null,
            ]);
            $booking->saveQuietly();

            $booking->stageLogs()->create(['from_stage' => $from, 'to_stage' => $target, 'user_id' => $user->id]);
            $this->audit->record('stage_changed', $booking, ['stage' => $from->value], ['stage' => $target->value]);

            return $booking;
        });
    }

    /**
     * Agents a file may be given to: the user's team, or everyone with scope all. Empty for own scope.
     *
     * @return Collection<int, User>
     */
    public function assignableAgents(User $actor): Collection
    {
        $scope = $actor->scopeFor('booking');

        if (! $scope->reachesOthers()) {
            return collect();
        }

        $ids = $this->scopes->userIdsForScope($actor, $scope);

        return User::query()->active()
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->orderBy('name')
            ->get();
    }

    /**
     * Give the file to another agent. Its drafts and open follow-up calls move with it, and from now on the booking
     * counts for the new agent everywhere (lists, reminders, targets, profit).
     */
    public function assign(Booking $booking, int $agentId, User $actor): Booking
    {
        $previousId = (int) $booking->created_by;

        if ($agentId === $previousId) {
            return $booking;
        }

        $agent = $this->assignableAgents($actor)->firstWhere('id', $agentId);
        if (! $agent instanceof User) {
            throw ValidationException::withMessages(['agent_id' => 'You can only assign files to active people in your team.']);
        }

        return DB::transaction(function () use ($booking, $agent, $actor, $previousId): Booking {
            $previous = $booking->creator?->name;

            $booking->forceFill(['created_by' => $agent->id])->saveQuietly();
            $booking->setRelation('creator', $agent);
            $booking->drafts()->where('created_by', $previousId)->update(['created_by' => $agent->id]);
            $booking->followUps()->whereNull('completed_at')->where('assigned_to', $previousId)->update(['assigned_to' => $agent->id]);

            $this->audit->record('assigned', $booking, ['agent' => $previous], ['agent' => $agent->name]);

            if ($agent->id !== $actor->id) {
                $agent->notify(new PortalNotification(
                    PortalNotification::BOOKING_ASSIGNED,
                    'File assigned to you',
                    $booking->invoice_no.' · '.$booking->customer_name.' was assigned to you by '.$actor->name.'.',
                    route('sales.bookings.show', $booking->id),
                    ['booking_id' => $booking->id],
                ));
            }

            return $booking;
        });
    }

    /**
     * Soft delete. The row and its invoice number stay, so the number is never reused.
     */
    public function delete(Booking $booking): void
    {
        DB::transaction(fn () => $booking->delete());
    }

    /**
     * Issued and Clear bookings are read-only for everyone except the Creator.
     */
    public function canEditCore(Booking $booking, User $user): bool
    {

        return ! $booking->isLocked() || $user->isCreator();
        //   dd($check);z

    }

    /**
     * The rate in force on the booking date, kept on the booking. Later rate changes never alter it.
     * Only the Creator may override it (with a reason).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: bool} rate, overridden
     */
    private function exchangeRate(array $data, User $user, ?Booking $booking): array
    {
        $currency = strtoupper((string) $data['supplier_cost_currency']);

        if ($user->isCreator() && filled($data['exchange_rate_override'] ?? null) && $currency !== 'GBP') {
            if (blank($data['exchange_rate_override_reason'] ?? null)) {
                throw ValidationException::withMessages(['exchange_rate_override_reason' => 'Give a reason for overriding the exchange rate.']);
            }

            return [(string) $data['exchange_rate_override'], true];
        }

        if ($booking !== null && strtoupper($booking->supplier_cost_currency) === $currency && ! $this->isClearingOverride($data, $user, $booking)) {
            return [(string) $booking->exchange_rate_used, (bool) $booking->exchange_rate_overridden];
        }

        $date = $booking?->created_at?->copy()->timezone(company_tz()) ?? company_today();

        return [$this->rates->rate($currency, $date instanceof Carbon ? $date->toDateString() : $date), false];
    }

    /**
     * The Creator removed an earlier override: go back to the rate in force.
     *
     * @param  array<string, mixed>  $data
     */
    private function isClearingOverride(array $data, User $user, Booking $booking): bool
    {
        return $user->isCreator() && $booking->exchange_rate_overridden && array_key_exists('exchange_rate_override', $data) && blank($data['exchange_rate_override']);
    }

    /**
     * Full = received equals the sale price. Partial = less than the sale price, with a due date.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $figures
     */
    private function checkPayment(array $data, array $figures, bool $creating): void
    {
        $type = $data['payment_type'] ?? PaymentType::Partial->value;
        $received = $figures['received_total'];

        if ($type === PaymentType::Full->value && ! Money::equals($received, $figures['sale_price'])) {
            throw ValidationException::withMessages([
                $creating ? 'received_now' : 'payment_type' => 'For a full payment the amount received must equal the sale price ('.Money::format($figures['sale_price']).').',
            ]);
        }

        if ($type === PaymentType::Partial->value) {
            if ($creating && Money::compare($received, $figures['sale_price']) >= 0 && Money::isPositive($figures['sale_price'])) {
                throw ValidationException::withMessages(['received_now' => 'A partial payment must be less than the sale price. Choose Full instead.']);
            }

            if (Money::isPositive($figures['remaining']) && blank($data['due_date'] ?? null)) {
                throw ValidationException::withMessages(['due_date' => 'A partial payment needs a due date.']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $figures
     * @return array<string, string>
     */
    private function figures(array $figures): array
    {
        return Arr::only($figures, ['sale_price', 'supplier_cost_gbp', 'card_charges_total', 'profit']);
    }

    /**
     * @param  list<array<string, mixed>>  $passengers
     */
    private function savePassengers(Booking $booking, array $passengers): void
    {
        foreach ($passengers as $index => $passenger) {
            $row = Arr::only($passenger, self::PASSENGER_FIELDS);
            foreach (['fare', 'admin_fees', 'additional_taxes', 'card_charges_deduction', 'payment_received_from_card'] as $money) {
                $row[$money] = Money::round($row[$money] ?? '0');
            }

            $booking->passengers()->create([...$row, 'position' => $index + 1]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: ?string, name: string, phone: ?string, email: ?string, post_code: ?string}
     */
    private function customerDetails(array $data): array
    {
        return [
            'title' => $data['title'] ?? null,
            'name' => (string) $data['customer_name'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'post_code' => $data['post_code'] ?? null,
        ];
    }

    private function convertInquiry(Booking $booking): void
    {
        if ($booking->inquiry_id === null) {
            return;
        }

        $inquiry = Inquiry::query()->find($booking->inquiry_id);
        $inquiry?->update(['status' => InquiryStatus::Converted, 'converted_booking_id' => $booking->id]);
    }
}
