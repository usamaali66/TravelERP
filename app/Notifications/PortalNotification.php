<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One class for every in-app notification (the bell). The "kind" tells them apart:
 * due_payment_alert, flight_reminder, followup_overdue, inquiry_assigned, target_approaching, follow_up_assigned.
 */
class PortalNotification extends Notification
{
    public const DUE_PAYMENT = 'due_payment_alert';

    public const FLIGHT_REMINDER = 'flight_reminder';

    public const FOLLOWUP_OVERDUE = 'followup_overdue';

    public const INQUIRY_ASSIGNED = 'inquiry_assigned';

    public const TARGET_APPROACHING = 'target_approaching';

    public const FOLLOWUP_ASSIGNED = 'follow_up_assigned';

    /** @var array<string, array{0: string, 1: string, 2: string}> kind => [label, icon, tile] */
    public const KINDS = [
        self::DUE_PAYMENT => ['Payment due', 'card', 'tile-danger'],
        self::FLIGHT_REMINDER => ['Flight reminder', 'plane', 'tile-info'],
        self::FOLLOWUP_OVERDUE => ['Follow-up overdue', 'phone', 'tile-danger'],
        self::INQUIRY_ASSIGNED => ['Inquiry assigned', 'inbox', 'tile-info'],
        self::TARGET_APPROACHING => ['Target approaching', 'target', 'tile-success'],
        self::FOLLOWUP_ASSIGNED => ['Follow-up assigned', 'phone', 'tile-warning'],
    ];

    /**
     * @param  array<string, mixed>  $extra  free data (e.g. booking_id, day) used to keep notifications unique
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $url = null,
        public readonly array $extra = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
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
            ...$this->extra,
        ];
    }
}
