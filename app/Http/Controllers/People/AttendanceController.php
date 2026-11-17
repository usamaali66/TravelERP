<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Read-only attendance (it records itself at sign-in and sign-out).
 */
class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->user();

        $rows = Attendance::query()->visibleTo($user)->with('user')
            ->when($request->filled('person'), fn (Builder $q) => $q->where('user_id', (int) $request->query('person')))
            ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('date', '>=', (string) $request->query('from')))
            ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('date', '<=', (string) $request->query('to')))
            ->when($request->boolean('late'), fn (Builder $q) => $q->where('is_late', true))
            ->when($request->boolean('early'), fn (Builder $q) => $q->where('left_early', true))
            ->orderByDesc('date')->orderBy('user_id')
            ->paginate($this->perPage($request));

        return view('people.attendance.index', [
            'rows' => $rows,
            'people' => $user->scopeFor('attendance')->reachesOthers() ? User::query()->visibleTo($user, 'attendance')->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }
}
