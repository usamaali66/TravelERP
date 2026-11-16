<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WebhookDiscordNotifier implements DiscordNotifier
{
    public function __construct(private readonly string $webhookUrl) {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(string $message): bool
    {
        try {
            // Discord rejects messages longer than 2000 characters.
            $response = Http::timeout(10)->post($this->webhookUrl, ['content' => mb_substr($message, 0, 1990)]);

            if ($response->failed()) {
                Log::warning('[discord] webhook answered '.$response->status());
            }

            return $response->successful();
        } catch (Throwable $e) {
            Log::warning('[discord] '.$e->getMessage());

            return false;
        }
    }
}
