@extends('layouts.app')
@section('title', 'Targets')

@section('content')
    <x-page-header title="Targets" :crumbs="['Performance' => route('sales.performance.index'), 'Targets' => null]">
        @perm('target', 'create')
            <x-button icon="plus" :href="route('sales.targets.create')">Set a target</x-button>
        @endperm
    </x-page-header>

    <x-card title="This month" :flush="true" class="c-resource">
        @php
            $count = fn ($number): string => (int) $number.' '.str('booking')->plural((int) $number);
        @endphp
        <x-table :rows="$rows" empty="No agents" minWidth="760">
            <x-slot:head><x-th>Agent</x-th><x-th>Target</x-th><x-th>Achieved</x-th><x-th>Remaining</x-th><x-th>Progress</x-th></x-slot:head>
            @foreach ($rows as $row)
                @php
                    $p = $row['progress'];
                    // One line for the bookings target and one for the profit target, whichever are set.
                    $lines = array_values(array_filter([
                        $p['target_bookings'] !== null ? ['target' => $count($p['target_bookings']), 'achieved' => $count($p['bookings']), 'remaining' => $count($p['remaining_bookings']), 'percent' => $p['bookings_percent']] : null,
                        $p['target_profit'] !== null ? ['target' => money($p['target_profit']), 'achieved' => money($p['profit']), 'remaining' => money($p['remaining_profit']), 'percent' => $p['profit_percent']] : null,
                    ]));
                @endphp
                <tr>
                    <td><strong>{{ $row['agent']->name }}</strong></td>
                    <td>
                        @forelse ($lines as $line)<span class="target-cell">{{ $line['target'] }}</span>@empty<span class="target-cell">Not set</span>@endforelse
                    </td>
                    <td>
                        @forelse ($lines as $line)
                            <span class="target-cell">{{ $line['achieved'] }}</span>
                        @empty
                            <span class="target-cell">{{ $count($p['bookings']) }}</span><span class="target-cell">{{ money($p['profit']) }}</span>
                        @endforelse
                    </td>
                    <td>
                        @forelse ($lines as $line)<span class="target-cell">{{ $line['remaining'] }}</span>@empty<span class="target-cell">—</span>@endforelse
                    </td>
                    <td style="min-width:180px">
                        @forelse ($lines as $line)
                            <span class="target-cell">
                                <span class="progress-track"><span @class(['progress-fill', 'fill-green' => $line['percent'] >= 100]) style="width: {{ min(100, $line['percent']) }}%"></span></span>
                                <small class="muted">{{ $line['percent'] }}%</small>
                            </span>
                        @empty
                            <span class="target-cell">—</span>
                        @endforelse
                    </td>
                </tr>
            @endforeach
        </x-table>
    </x-card>

    <x-card title="History" :flush="true" class="mt c-resource">
        <x-table :rows="$history" empty="No targets set yet" minWidth="640">
            <x-slot:head><x-th>Agent</x-th><x-th>From</x-th><x-th numeric>Bookings</x-th><x-th numeric>Profit</x-th><x-th>Set by</x-th><x-th>When</x-th></x-slot:head>
            @foreach ($history as $target)
                <tr>
                    <td>{{ $target->user?->name }}</td>
                    <td>{{ $target->effective_from->format('M Y') }}</td>
                    <td class="num">{{ $target->target_bookings ?? '—' }}</td>
                    <td class="num">{{ $target->target_profit_gbp !== null ? money($target->target_profit_gbp) : '—' }}</td>
                    <td>{{ $target->setter?->name }}</td>
                    <td class="muted">{{ fmt_datetime($target->created_at) }}</td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
