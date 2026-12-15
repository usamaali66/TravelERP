<?php

namespace App\Services\Booking;

use App\Enums\DraftStatus;
use App\Mail\DraftMail;
use App\Models\Booking;
use App\Models\BookingDraft;
use App\Models\DraftType;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\DocumentService;
use App\Services\Invoice\InvoiceNumberGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Booking drafts (date change, e-ticket ... any type the Creator defines).
 * Only a date-change draft can be applied: the booking's dates then change in one transaction.
 */
class DraftService
{
    public function __construct(
        private readonly InvoiceNumberGenerator $numbers,
        private readonly DocumentService $documents,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Validation rules for the dynamic fields of a draft type.
     *
     * @return array<string, list<string>>
     */
    public function rules(DraftType $type): array
    {
        $rules = [];

        foreach ($type->fields() as $field) {
            $required = ! empty($field['required']) ? 'required' : 'nullable';
            $rules['data.'.$field['key']] = match ($field['type']) {
                'date' => [$required, 'date'],
                'number' => [$required, 'numeric', 'min:-99999999', 'max:99999999'],
                'textarea' => [$required, 'string', 'max:10000'],
                'select' => [$required, 'in:'.implode(',', $field['options'] ?? [])],
                'file' => ['nullable', ...DocumentService::fileRules()],
                default => [$required, 'string', 'max:255'],
            };
        }

        return $rules;
    }

    /**
     * Initial values: fields marked "prefill" copy the booking attribute (e.g. the airline segments), letters start
     * from their template, and a date-change draft starts from the current dates.
     *
     * @return array<string, mixed>
     */
    public function defaults(DraftType $type, Booking $booking): array
    {
        $values = [];

        foreach ($type->fields() as $field) {
            if (! empty($field['prefill'])) {
                $values[$field['key']] = (string) $booking->getAttribute($field['prefill']);
            }
            if (! empty($field['template'])) {
                $values[$field['key']] = DraftLetter::start($field['template'], $booking);
            }
        }

        if ($type->isDateChange()) {
            $values['old_departure_date'] = $booking->departure_date->toDateString();
            $values['old_return_date'] = $booking->return_date?->toDateString();
        }

        if ($type->slug === 'e-ticket') {
            $values['baggage'] = $booking->baggage;
            $values['passenger_names'] = $booking->passengers->map(fn ($p) => $p->fullName())->implode("\n");
            $values['eticket_numbers'] = $booking->passengers->pluck('eticket_number')->filter()->implode("\n");
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $files
     */
    public function create(Booking $booking, DraftType $type, array $data, ?string $notes, User $user, array $files = []): BookingDraft
    {
        return DB::transaction(function () use ($booking, $type, $data, $notes, $user, $files): BookingDraft {
            $draft = BookingDraft::query()->create([
                'draft_no' => $this->numbers->nextDraft(),
                'booking_id' => $booking->id,
                'draft_type_id' => $type->id,
                'status' => DraftStatus::Draft,
                'data' => $this->clean($type, $data),
                'notes' => $notes,
                'created_by' => $user->id,
            ]);

            $this->attach($draft, $files, $user);

            return $draft;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $files
     */
    public function update(BookingDraft $draft, array $data, ?string $notes, User $user, array $files = []): BookingDraft
    {
        $this->guardEditable($draft);

        return DB::transaction(function () use ($draft, $data, $notes, $user, $files): BookingDraft {
            $draft->update(['data' => [...($draft->data ?? []), ...$this->clean($draft->type, $data)], 'notes' => $notes]);
            $this->attach($draft, $files, $user);

            return $draft;
        });
    }

    public function changeStatus(BookingDraft $draft, DraftStatus $status): BookingDraft
    {
        if ($status === DraftStatus::Applied) {
            throw ValidationException::withMessages(['status' => 'Use "Apply" to apply a date-change draft.']);
        }

        $this->guardEditable($draft);
        $draft->update(['status' => $status]);

        return $draft;
    }

    /**
     * Date change: the booking's departure and return dates update and the draft becomes Applied.
     */
    public function apply(BookingDraft $draft): Booking
    {
        if (! $draft->type->isDateChange()) {
            throw ValidationException::withMessages(['draft' => 'Only a date-change draft can be applied.']);
        }

        $this->guardEditable($draft);

        $departure = $draft->value('new_departure_date');
        $return = $draft->value('new_return_date');

        if (blank($departure)) {
            throw ValidationException::withMessages(['draft' => 'The draft has no new departure date.']);
        }
        if (filled($return) && $return < $departure) {
            throw ValidationException::withMessages(['draft' => 'The new return date is before the new departure date.']);
        }

        return DB::transaction(function () use ($draft, $departure, $return): Booking {
            $booking = $draft->booking;
            $old = ['departure_date' => $booking->departure_date->toDateString(), 'return_date' => $booking->return_date?->toDateString()];

            $booking->forceFill([
                'departure_date' => $departure,
                'return_date' => filled($return) ? $return : $booking->return_date,
            ])->save();

            $draft->update(['status' => DraftStatus::Applied]);
            $this->audit->record('applied', $draft, $old, [
                'departure_date' => $departure,
                'return_date' => filled($return) ? $return : $old['return_date'],
            ], bookingId: $booking->id);

            return $booking;
        });
    }

    public function email(BookingDraft $draft): bool
    {
        if (blank($draft->booking->email)) {
            return false;
        }

        try {
            Mail::to($draft->booking->email)->sendNow(new DraftMail($draft));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function guardEditable(BookingDraft $draft): void
    {
        if ($draft->status === DraftStatus::Applied) {
            throw ValidationException::withMessages(['draft' => 'This draft was applied and can no longer change.']);
        }
    }

    /**
     * Keep only the type's own fields (file fields are stored as documents).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clean(DraftType $type, array $data): array
    {
        $clean = [];
        foreach ($type->fields() as $field) {
            if ($field['type'] !== 'file' && array_key_exists($field['key'], $data)) {
                $clean[$field['key']] = $data[$field['key']];
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, UploadedFile>  $files
     */
    private function attach(BookingDraft $draft, array $files, User $user): void
    {
        foreach ($files as $file) {
            $this->documents->upload($draft, $file, 'draft_attachment', $user);
        }
    }
}
