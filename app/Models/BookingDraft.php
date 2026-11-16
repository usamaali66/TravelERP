<?php

namespace App\Models;

use App\Enums\DraftStatus;
use App\Traits\Auditable;
use App\Traits\VisibleToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BookingDraft extends BaseModel
{
    use Auditable, HasFactory, SoftDeletes, VisibleToUser;

    public const SCOPE_FEATURE = 'booking_draft';

    public const OWNER_COLUMN = 'created_by';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'status' => DraftStatus::class,
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }

    /** @return BelongsTo<DraftType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(DraftType::class, 'draft_type_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function value(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    public function auditLabel(): string
    {
        return (string) $this->draft_no;
    }
}
