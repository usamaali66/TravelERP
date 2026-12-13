<?php

namespace App\Services\Notifications;

use App\Enums\DiscordChannel;

/**
 * Posts a message to one of the company Discord channels.
 */
interface DiscordNotifier
{
    /** True when the channel has a webhook (otherwise its messages are only logged). */
    public function isConfigured(DiscordChannel $channel): bool;

    /**
     * @return bool true when the message was delivered to Discord
     */
    public function send(string $message, DiscordChannel $channel): bool;
}
