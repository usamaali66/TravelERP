<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\Performance\DashboardService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * The dashboard shell is open to every signed-in user; its widgets need the "dashboard"
     * View switch, and each widget only shows data inside the user's scope.
     */
    public function __invoke(DashboardService $dashboard): View
    {
        $user = $this->user();
        $hour = (int) company_now()->format('G');

        $data = [
            'user' => $user,
            'greeting' => match (true) {
                $hour < 12 => 'Good morning',
                $hour < 17 => 'Good afternoon',
                default => 'Good evening',
            },
            'isNight' => $hour >= 19 || $hour < 6,
            'showWidgets' => $user->canDo('dashboard'),
            'canBook' => $user->canDo('booking') && Route::has('sales.bookings.index'),
            'counts' => [],
        ];

        if ($data['showWidgets']) {
            $data['counts'] = $dashboard->counts($user);
        }

        if ($data['showWidgets'] && $data['canBook']) {
            $data += [
                'sales' => $dashboard->sales($user),
                'trend' => $dashboard->trend($user),
                'tiles' => $dashboard->tiles($user),
                'pipeline' => $dashboard->pipeline($user),
                'upcoming' => $dashboard->upcomingFlights($user),
                'reminders' => $dashboard->flightReminders($user),
                'reminderCount' => Booking::query()->visibleTo($user)->inReminderWindow()->count(),
                'sources' => $dashboard->paymentSources($user),
                'recent' => $dashboard->recentBookings($user),
                'newBookings' => $dashboard->monthBookings($user, request()->query('month')),
                'destinations' => $dashboard->topDestinations($user),
                'due' => $dashboard->dueAlerts($user),
                // The Creator sees the whole business; everyone else their own target.
                'business' => $user->isCreator() ? $dashboard->business($user) : null,
                'overall' => $user->isCreator() ? $dashboard->overall($user) : null,
                'target' => ! $user->isCreator() && $user->canDo('target') ? $dashboard->target($user) : null,
                'followUps' => $user->canDo('followup') && Route::has('sales.followups.index') ? $dashboard->followUpTags($user) : null,
                'monthLabel' => Carbon::now(company_tz())->format('F Y'),
            ];
        }
        // dd($data['trend']['current']);

        return view('dashboard.index', $data);
    }
}
