<?php

namespace App\Notifications;

use App\Enums\DiscordChannel;
use App\Models\User;
use App\Notifications\Channels\DiscordNotificationChannel;
use Illuminate\Notifications\Notification;

/**
 * One class for every in-app notification (the bell). The "kind" tells them apart:
 * due_payment_alert, flight_reminder, followup_overdue, inquiry_assigned, booking_assigned, target_approaching, follow_up_assigned,
 * payment_added (admin only, prominent: pop-up, sound and desktop alert).
 * Each kind is also posted to its Discord channel (DISCORD_CHANNELS).
 */
class PortalNotification extends Notification
{
    public const DUE_PAYMENT = 'due_payment_alert';

    public const FLIGHT_REMINDER = 'flight_reminder';

    public const FOLLOWUP_OVERDUE = 'followup_overdue';

    public const INQUIRY_ASSIGNED = 'inquiry_assigned';

    public const BOOKING_ASSIGNED = 'booking_assigned';

    public const TARGET_APPROACHING = 'target_approaching';

    public const FOLLOWUP_ASSIGNED = 'follow_up_assigned';

    public const PAYMENT_ADDED = 'payment_added';

    /** @var array<string, array{0: string, 1: string, 2: string}> kind => [label, icon, tile] */
    public const KINDS = [
        self::DUE_PAYMENT => ['Payment due', 'card', 'tile-danger'],
        self::FLIGHT_REMINDER => ['Flight reminder', 'plane', 'tile-info'],
        self::FOLLOWUP_OVERDUE => ['Follow-up overdue', 'phone', 'tile-danger'],
        self::INQUIRY_ASSIGNED => ['Inquiry assigned', 'inbox', 'tile-info'],
        self::BOOKING_ASSIGNED => ['File assigned', 'plane', 'tile-info'],
        self::TARGET_APPROACHING => ['Target approaching', 'target', 'tile-success'],
        self::FOLLOWUP_ASSIGNED => ['Follow-up assigned', 'phone', 'tile-warning'],
        self::PAYMENT_ADDED => ['Payment received', 'card', 'tile-success'],
    ];

    /** Kinds shown prominently: a pop-up, a sound and a desktop alert, not just a line in the bell. */
    public const PRIORITY_KINDS = [self::PAYMENT_ADDED];

    /**
     * Discord channel of each kind. Left out because they are posted elsewhere: flight reminders (ReminderService),
     * assigned follow-ups and due payments (DiscordAlerts, in their own channels).
     *
     * @var array<string, DiscordChannel>
     */
    public const DISCORD_CHANNELS = [
        self::FOLLOWUP_OVERDUE => DiscordChannel::FollowUps,
        self::INQUIRY_ASSIGNED => DiscordChannel::SalesTeam,
        self::BOOKING_ASSIGNED => DiscordChannel::SalesTeam,
        self::TARGET_APPROACHING => DiscordChannel::SalesTeam,
    ];

    /** @var array<string, string> */
    private const DISCORD_ICONS = [
        self::DUE_PAYMENT => '💷',
        self::FOLLOWUP_OVERDUE => '🔴',
        self::INQUIRY_ASSIGNED => '📩',
        self::BOOKING_ASSIGNED => '📁',
        self::TARGET_APPROACHING => '🎯',
        self::FOLLOWUP_ASSIGNED => '📞',
        self::PAYMENT_ADDED => '💷',
    ];

    /**
     * @param  array<string, mixed>  $extra  free data (e.g. booking_id, day) used to keep notifications unique
     * @param  bool  $postToDiscord  false when the same event is already posted for another recipient
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $url = null,
        public readonly array $extra = [],
        public readonly bool $postToDiscord = true,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->discordChannel() !== null ? ['database', DiscordNotificationChannel::class] : ['database'];
    }

    public function discordChannel(): ?DiscordChannel
    {
        return $this->postToDiscord ? (self::DISCORD_CHANNELS[$this->kind] ?? null) : null;
    }

    /**
     * "@jenny 💷 **Payment due** · Call YFHL41 and collect GBP 500.00" and the portal link.
     */
    public function toDiscord(User $notifiable): string
    {
        $line = $notifiable->discordMention().' '.(self::DISCORD_ICONS[$this->kind] ?? '🔔').' **'.$this->title.'** · '.$this->message;

        return $this->url !== null ? $line."\n<".$this->url.'>' : $line;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        [, $icon, $tile] = self::KINDS[$this->kind] ?? ['Notification', 'bell', 'tile-info'];

        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'icon' => $icon,
            'tile' => $tile,
            'priority' => in_array($this->kind, self::PRIORITY_KINDS, true),
            ...$this->extra,
        ];
    }
}
