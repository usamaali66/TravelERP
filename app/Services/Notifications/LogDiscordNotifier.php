<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Log;

/**
 * Fallback used when DISCORD_WEBHOOK_URL is empty: the message is logged and nothing fails.
 */
class LogDiscordNotifier implements DiscordNotifier
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function send(string $message): bool
    {
        Log::info('[discord:not-configured] '.$message);

        return false;
    }
}
