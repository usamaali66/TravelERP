<?php

namespace App\Http\Middleware;

use App\Jobs\PostToDiscord;
use App\Services\Followup\FollowUpService;
use App\Services\Notifications\DueDateReminders;
use App\Services\Notifications\ReminderHeartbeat;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

use function Illuminate\Support\defer;

/**
 * Backup for a server whose cron job is not running: while somebody uses the portal, due Discord reminders are
 * posted after the page has been sent, at most once a minute. It does nothing while the cron job works.
 */
class SendMissedReminders
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('yourflights.web_reminders')
            && $request->isMethod('GET')
            && ! ReminderHeartbeat::isRunning()
            && Cache::add('yf.reminders.web', true, 60)) {
            defer(fn () => PostToDiscord::immediately(function (): void {
                app(FollowUpService::class)->remindDue();
                app(DueDateReminders::class)->run();
            }))->always();
        }

        return $next($request);
    }
}
