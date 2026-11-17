<?php

namespace App\Services\Performance;

use App\Models\User;
use App\Notifications\PortalNotification;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/**
 * "Target approaching": once per month per agent, when target_alert_percent is reached.
 */
class TargetAlertService
{
    public function __construct(private readonly TargetService $targets) {}

    public function check(?Carbon $now = null): int
    {
        $now = ($now ?? Carbon::now(Settings::timezone()))->copy();
        $threshold = max(1, Settings::int('target_alert_percent', 80));
        $count = 0;

        User::query()->active()->whereHas('bookings')->each(function (User $user) use ($now, $threshold, &$count): void {
            $progress = $this->targets->progress($user, $now);
            $target = $progress['target'];

            if ($target === null || $progress['percent'] < $threshold) {
                return;
            }

            $monthKey = 'target:'.$user->id.':'.$now->format('Y-m');
            if ($user->notifications()->where('data', 'like', '%"target_key":"'.$monthKey.'"%')->exists()) {
                return;
            }

            $user->notify(new PortalNotification(
                PortalNotification::TARGET_APPROACHING,
                $progress['reached'] ? 'Target reached' : 'Target approaching',
                'You have reached '.$progress['percent'].'% of your target for '.$now->format('F Y').'.',
                route('dashboard'),
                ['target_key' => $monthKey],
            ));
            $target->forceFill(['alerted_at' => now()])->saveQuietly();
            $count++;
        });

        return $count;
    }
}
