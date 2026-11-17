@extends('layouts.app')
@section('title', 'Leaves')

@section('content')
    <x-page-header title="Leaves" :crumbs="['Leaves' => null]">
        @perm('leave', 'create')
            <x-button icon="plus" :href="route('people.leaves.create')">Request leave</x-button>
        @endperm
    </x-page-header>

    <div class="grid-4 mb" data-anim-stagger>
        @php($rings = [
            ['Planned left', $balance->plannedLeft(), $balance->planned_total],
            ['Emergency left', $balance->emergencyLeft(), $balance->emergency_total],
        ])
        @foreach ($rings as [$label, $left, $total])
            <div class="glass-card balance-ring">
                <svg viewBox="0 0 42 42" aria-hidden="true">
                    <circle cx="21" cy="21" r="16" fill="none" stroke="var(--primary-100)" stroke-width="5"/>
                    <circle cx="21" cy="21" r="16" fill="none" stroke="var(--primary)" stroke-width="5" stroke-linecap="round"
                        stroke-dasharray="{{ $total > 0 ? round($left / $total * 100.5, 1) : 0 }} 100.5" transform="rotate(-90 21 21)" class="ring-sweep"/>
                </svg>
                <div><strong>{{ $left }} / {{ $total }}</strong><small>{{ $label }} ({{ $year }})</small></div>
            </div>
        @endforeach
        <x-stat-card label="Used this year" :value="$balance->planned_used + $balance->emergency_used" icon="calendar" />
        <x-stat-card label="Approval" :value="$approval ? 'Needed' : 'Automatic'" :count="false" icon="check" />
    </div>

    <div class="alert alert-info mb"><x-icon name="info" /><span>Days are calendar days (weekends and holidays count). Planned days are used first, then emergency days; days the balance does not cover are unpaid and are deducted on the salary slip.</span></div>

    <x-card :flush="true" class="c-resource">
        <x-filters :search="false" :reset="route('people.leaves.index')">
            @if ($people->count() > 1)
                <label class="c-filter"><span>Person</span>
                    <select name="person"><option value="">Everyone</option>
                        @foreach ($people as $id => $name)<option value="{{ $id }}" @selected((string) request('person') === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                </label>
            @endif
            <label class="c-filter"><span>Year</span><input type="number" name="year" value="{{ $year }}" min="2020" max="2100"></label>
            <label class="c-filter"><span>Status</span>
                <select name="status"><option value="">All</option>
                    @foreach (\App\Enums\LeaveStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select>
            </label>
        </x-filters>

        <x-table :rows="$rows" empty="No leave this year" minWidth="900">
            <x-slot:head><x-th>Person</x-th><x-th>From</x-th><x-th>To</x-th><x-th numeric>Days</x-th><x-th>Paid from</x-th><x-th numeric>Unpaid</x-th><x-th>Reason</x-th><x-th>Status</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
            @foreach ($rows as $leave)
                <tr @class(['range-sweep' => session('leave_added') === $leave->id])>
                    <td>{{ $leave->user?->name }}</td>
                    <td>{{ fmt_date($leave->from_date) }}</td>
                    <td>{{ fmt_date($leave->to_date) }}</td>
                    <td class="num"><strong>{{ $leave->days_total }}</strong></td>
                    <td>{{ $leave->planned_days }} planned · {{ $leave->emergency_days }} emergency</td>
                    <td class="num">@if ($leave->unpaid_days)<span class="text-danger">{{ $leave->unpaid_days }}</span>@else 0 @endif</td>
                    <td class="muted">{{ \Illuminate\Support\Str::limit((string) $leave->reason, 40) }}</td>
                    <td><x-badge :status="$leave->status->badge()">{{ $leave->status->label() }}</x-badge></td>
                    <td><div class="c-row-actions">
                        @if ($leave->status === \App\Enums\LeaveStatus::Pending && auth()->user()->canDo('leave', 'update') && auth()->user()->scopeFor('leave')->reachesOthers() && $leave->user_id !== auth()->id())
                            <form method="POST" action="{{ route('people.leaves.decide', $leave->id) }}">@csrf<input type="hidden" name="status" value="approved"><button class="secondary-button" type="submit">Approve</button></form>
                            <form method="POST" action="{{ route('people.leaves.decide', $leave->id) }}">@csrf<input type="hidden" name="status" value="rejected"><button class="secondary-button is-danger" type="submit">Reject</button></form>
                        @endif
                        @perm('leave', 'edit')<a class="secondary-button" href="{{ route('people.leaves.edit', $leave->id) }}">Edit</a>@endperm
                        @perm('leave', 'delete')<a class="secondary-button is-danger" href="{{ route('people.leaves.delete', $leave->id) }}">Delete</a>@endperm
                    </div></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
