<?php

namespace App\Services\Notifications;

use App\Enums\DiscordChannel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One webhook per Discord channel. A channel without a webhook logs the message and nothing fails.
 */
class WebhookDiscordNotifier implements DiscordNotifier
{
    /**
     * @param  array<string, string|null>  $webhooks  DiscordChannel value => webhook URL
     */
    public function __construct(private readonly array $webhooks) {}

    public function isConfigured(DiscordChannel $channel): bool
    {
        return filled($this->webhooks[$channel->value] ?? null);
    }

    public function send(string $message, DiscordChannel $channel): bool
    {
        if (! $this->isConfigured($channel)) {
            Log::info('[discord:not-configured] '.$channel->label().' '.$message);

            return false;
        }

        try {
            $response = Http::timeout(10)->post((string) $this->webhooks[$channel->value], [
                // Discord rejects messages longer than 2000 characters.
                'content' => mb_substr($message, 0, 1990),
                // Only user mentions ping: text typed by customers or staff can never ping @everyone or a role.
                'allowed_mentions' => ['parse' => ['users']],
            ]);

            if ($response->failed()) {
                Log::warning('[discord] '.$channel->label().' webhook answered '.$response->status());
            }

            return $response->successful();
        } catch (Throwable $e) {
            Log::warning('[discord] '.$channel->label().' '.$e->getMessage());

            return false;
        }
    }
}
