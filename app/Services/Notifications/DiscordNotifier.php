<?php

namespace App\Services\Notifications;

/**
 * Posts a message to the company Discord channel.
 */
interface DiscordNotifier
{
    /** True when a real webhook is configured (otherwise messages are only logged). */
    public function isConfigured(): bool;

    /**
     * @return bool true when the message was delivered to Discord
     */
    public function send(string $message): bool;
}
