<?php

namespace App\View\Composers;

use App\Models\Booking;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * Data for the page shell: the sidebar menu (filtered by what the user may View),
 * the top-bar KPI chips, the notification bell and the company branding.
 */
class ShellComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        $canBook = $user->canDo('booking') && Route::has('sales.bookings.index');
        $reminders = $canBook ? Booking::query()->visibleTo($user)->inReminderWindow()->count() : 0;

        $view->with([
            'shellUser' => $user,
            'shellMenu' => $this->menu($user),
            'shellReminders' => $reminders,
            'shellChips' => $canBook ? [
                ['label' => 'Bookings today', 'icon' => 'plane', 'tile' => 'tile-primary', 'value' => Booking::query()->visibleTo($user)->createdToday()->count(), 'url' => route('sales.bookings.index', ['list' => 'view', 'today' => 1])],
                ['label' => 'Flights in 1–3 days', 'icon' => 'calendar', 'tile' => 'tile-warning', 'value' => $reminders, 'url' => route('sales.bookings.index', ['list' => 'reminder'])],
                ['label' => 'Overdue payments', 'icon' => 'alert', 'tile' => 'tile-danger', 'value' => Booking::query()->visibleTo($user)->overdue()->count(), 'url' => route('sales.bookings.index', ['list' => 'view', 'overdue' => 1])],
            ] : [],
            'shellUnread' => $user->unreadNotifications()->count(),
            'shellNotifications' => $user->notifications()->limit(10)->get(),
            'shellCompany' => Settings::string('company_name', 'Your Flight Hub Ltd'),
            'shellLogo' => Settings::string('company_logo'),
            'shellAnimOff' => ! Settings::bool('animations_enabled', true) || $user->reduce_motion,
        ]);
    }

    /**
     * @return list<array{group: ?string, items: list<array<string, mixed>>}>
     */
    private function menu(User $user): array
    {
        $groups = [];

        foreach (config('menu', []) as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                if (! $this->visible($user, $item)) {
                    continue;
                }

                $children = [];
                foreach ($item['children'] ?? [] as $child) {
                    if (! $this->visible($user, $child)) {
                        continue;
                    }
                    $children[] = [...$child, 'url' => $this->url($child), 'active' => $this->isActive($child, true)];
                }

                // A parent that only groups children disappears when none of them is visible.
                if (($item['route'] ?? null) === null && $children === []) {
                    continue;
                }

                $items[] = [
                    ...$item,
                    'url' => $this->url($item),
                    'children' => $children,
                    'active' => $this->isActive($item, false) || collect($children)->contains('active', true),
                ];
            }

            if ($items !== []) {
                $groups[] = ['group' => $group['group'] ?? null, 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function visible(User $user, array $item): bool
    {
        $feature = $item['feature'] ?? null;

        if ($feature !== null && ! $user->canDo($feature)) {
            return false;
        }

        $route = $item['route'] ?? null;

        return $route === null || Route::has($route);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function url(array $item): ?string
    {
        $route = $item['route'] ?? null;

        return $route === null ? null : route($route, $item['params'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function isActive(array $item, bool $exactParams): bool
    {
        $route = $item['route'] ?? null;
        if ($route === null) {
            return false;
        }

        // sales.bookings.index matches every sales.bookings.* page.
        $prefix = substr($route, 0, (int) strrpos($route, '.'));
        $matches = $prefix !== '' ? request()->routeIs($prefix.'.*') : request()->routeIs($route);
        if ($route === 'dashboard' || $route === 'profile.show') {
            $matches = request()->routeIs($route);
        }

        if (! $matches || ! $exactParams) {
            return $matches;
        }

        foreach ($item['params'] ?? [] as $key => $value) {
            if ((string) request()->query($key, $this->defaultParam($key)) !== (string) $value) {
                return false;
            }
        }

        return request()->routeIs($route);
    }

    private function defaultParam(string $key): string
    {
        return match ($key) {
            'list' => 'view',
            'filter' => 'all',
            default => '',
        };
    }
}
