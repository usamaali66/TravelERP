<?php

namespace App\Jobs;

use App\Enums\DiscordChannel;
use App\Services\Notifications\DiscordNotifier;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * Posts one message to a Discord channel. now() sends it as soon as the action is done, without a queue worker
 * or cron job. The queued job is only the second try, for a message Discord refused.
 */
class PostToDiscord implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly DiscordChannel $channel,
        public readonly string $message,
    ) {
        $this->afterCommit();
    }

    private static bool $sendImmediately = false;

    /**
     * Run $work with every post sent at once (for work that already happens after the page has been sent).
     */
    public static function immediately(Closure $work): void
    {
        $before = self::$sendImmediately;
        self::$sendImmediately = true;

        try {
            $work();
        } finally {
            self::$sendImmediately = $before;
        }
    }

    /**
     * Send straight away: after the page has answered the browser (so Discord never slows down a sign-in or a save),
     * or at once from a command. Waits for the database transaction, so a rolled-back save posts nothing.
     */
    public static function now(DiscordChannel $channel, string $message): void
    {
        $immediately = self::$sendImmediately;

        DB::afterCommit(function () use ($channel, $message, $immediately): void {
            if ($immediately || request()->route() === null) {
                self::deliver($channel, $message);

                return;
            }

            defer(fn () => self::deliver($channel, $message))->always();
        });
    }

    private static function deliver(DiscordChannel $channel, string $message): void
    {
        $discord = app(DiscordNotifier::class);

        if (! $discord->send($message, $channel) && $discord->isConfigured($channel)) {
            self::dispatch($channel, $message)->delay(30);
        }
    }

    public function handle(DiscordNotifier $discord): void
    {
        if (! $discord->isConfigured($this->channel)) {
            $discord->send($this->message, $this->channel);

            return;
        }

        if (! $discord->send($this->message, $this->channel) && $this->attempts() < $this->tries) {
            // Usually a rate limit (Discord allows about 30 messages a minute per webhook).
            $this->release(30 * $this->attempts());
        }
    }
}
