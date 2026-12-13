<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReminderLog extends BaseModel
{
    use HasFactory;

    public const CHANNEL_DISCORD = 'discord';

    /** E-mail to the customer. */
    public const CHANNEL_EMAIL = 'email';

    /** E-mail to the agent of the file. */
    public const CHANNEL_AGENT_EMAIL = 'agent_email';

    public const CHANNELS = [self::CHANNEL_DISCORD, self::CHANNEL_AGENT_EMAIL, self::CHANNEL_EMAIL];

    public const STATUS_SENT = 'sent';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_FAILED = 'failed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'days_before' => 'integer',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class)->withTrashed();
    }
}
