<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\PostToDiscord;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Cron by URL, for hosts without a command-line cron (e.g. cron-job.org calling GET /api/cron/run?key=...).
 *
 * - /api/cron/run      every minute: runs the scheduled jobs that are due now (times from Settings,
 *                      same schedule as routes/console.php), then sends the queue (Discord posts, e-mails).
 * - /api/cron/queue    only sends the queue.
 * - /api/cron/{task}   runs one job now (every job is safe to run twice).
 *
 * Every URL needs ?key= equal to CRON_KEY in .env; without it (or when CRON_KEY is empty) the URL answers 404.
 */
class CronController extends Controller
{
    /** @var array<string, string> URL name => artisan command */
    public const TASKS = [
        'flight-reminders' => 'flights:remind',
        'daily-report' => 'discord:daily-digest',
        'due-alerts' => 'payments:due-alerts',
        'followups' => 'followups:flag-overdue',
        'followup-reminders' => 'followups:remind',
        'due-date-reminders' => 'duedates:remind',
        'targets' => 'targets:check',
        'documents-purge' => 'documents:purge',
        'leave-rollover' => 'leave:rollover',
    ];

    /** Seconds the queue is worked per call: cron services usually give up on a request after 30. */
    private const QUEUE_SECONDS = 25;

    public function __invoke(Request $request, ConsoleKernel $console): JsonResponse
    {
        $key = (string) config('yourflights.cron_key');
        abort_if($key === '' || ! hash_equals($key, (string) $request->query('key')), 404);

        // Keep going when the cron service stops waiting for the answer.
        ignore_user_abort(true);
        set_time_limit(120);

        $task = (string) $request->route('task');
        $lock = Cache::lock('yf.cron.'.$task, 120);
        if (! $lock->get()) {
            return response()->json(['ok' => true, 'task' => $task, 'status' => 'busy: the previous call is still running']);
        }

        try {
            $console->bootstrap();

            // Posts go out at once: work delayed until after the response is thrown away when a command finishes.
            $ran = [];
            PostToDiscord::immediately(function () use ($task, &$ran): void {
                $ran = match ($task) {
                    'run' => $this->runDueJobs(),
                    'queue' => [],
                    default => $this->runCommand(self::TASKS[$task]),
                };
                if (in_array($task, ['run', 'queue'], true)) {
                    $this->workQueue();
                }
            });

            return response()->json(['ok' => true, 'task' => $task, 'ran' => $ran, 'queue' => in_array($task, ['run', 'queue'], true) ? 'sent' : 'skipped']);
        } finally {
            $lock->release();
        }
    }

    /**
     * The scheduled jobs of routes/console.php that are due this minute, run inside this request.
     *
     * @return list<string>
     */
    private function runDueJobs(): array
    {
        $ran = [];

        /** @var Event $event */
        foreach (app(Schedule::class)->dueEvents(app()) as $event) {
            $command = collect(self::TASKS)->first(fn (string $command): bool => str_ends_with(rtrim((string) $event->command), $command));
            if ($command === null || ! $event->filtersPass(app())) {
                continue;
            }

            $ran = [...$ran, ...$this->runCommand($command)];
        }

        return $ran;
    }

    /**
     * @return list<string>
     */
    private function runCommand(string $command): array
    {
        Artisan::call($command);

        return [$command.': '.trim(Artisan::output())];
    }

    private function workQueue(): void
    {
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => self::QUEUE_SECONDS, '--sleep' => 0]);
    }
}
