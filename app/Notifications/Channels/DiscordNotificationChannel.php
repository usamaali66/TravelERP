<?php

namespace App\Notifications\Channels;

use App\Jobs\PostToDiscord;
use App\Models\User;
use App\Notifications\PortalNotification;
use Illuminate\Notifications\Notification;

/**
 * Copies a bell notification to its Discord channel (see PortalNotification::discordChannel()).
 * Sent after the page has answered, so Discord never slows down the request.
 */
class DiscordNotificationChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notification instanceof PortalNotification || ! $notifiable instanceof User) {
            return;
        }

        $channel = $notification->discordChannel();
        if ($channel === null) {
            return;
        }

        PostToDiscord::now($channel, $notification->toDiscord($notifiable));
    }
}
