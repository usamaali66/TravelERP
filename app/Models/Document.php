<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends BaseModel
{
    use Auditable, HasFactory, SoftDeletes;

    public const CATEGORY_PASSPORT = 'passport';

    /** Internal categories that are not offered in the upload dropdown. */
    public const INTERNAL_CATEGORIES = ['flight_details', 'penalty_evidence', 'draft_attachment'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'purge_after' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function documentable(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function isPdf(): bool
    {
        return $this->mime === 'application/pdf';
    }

    public function humanSize(): string
    {
        $size = (int) $this->size;

        return match (true) {
            $size >= 1048576 => number_format($size / 1048576, 1).' MB',
            $size >= 1024 => number_format($size / 1024).' KB',
            default => $size.' B',
        };
    }

    /**
     * The booking this document belongs to, whatever it is attached to.
     */
    public function booking(): ?Booking
    {
        $owner = $this->documentable;

        return match (true) {
            $owner instanceof Booking => $owner,
            $owner instanceof BookingDraft => $owner->booking,
            $owner instanceof BookingPayment => $owner->booking,
            $owner instanceof Penalty => $owner->booking,
            default => null,
        };
    }

    public function auditLabel(): string
    {
        return 'Document: '.$this->original_name;
    }

    public function auditBookingId(): ?int
    {
        return $this->booking()?->getKey();
    }
}
