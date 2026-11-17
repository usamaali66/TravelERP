@extends('layouts.app')
@section('title', 'Targets')

@section('content')
    <x-page-header title="Targets" :crumbs="['Performance' => route('sales.performance.index'), 'Targets' => null]">
        @perm('target', 'create')
            <x-button icon="plus" :href="route('sales.targets.create')">Set a target</x-button>
        @endperm
    </x-page-header>

    <x-card title="This month" :flush="true" class="c-resource">
        <x-table :rows="$rows" empty="No agents" minWidth="760">
            <x-slot:head><x-th>Agent</x-th><x-th>Target</x-th><x-th>Achieved</x-th><x-th>Remaining</x-th><x-th>Progress</x-th></x-slot:head>
            @foreach ($rows as $row)
                @php($p = $row['progress'])
                <tr>
                    <td><strong>{{ $row['agent']->name }}</strong></td>
                    <td>{{ $p['target'] ? ($p['target_profit'] !== null ? money($p['target_profit']) : $p['target_bookings'].' bookings') : 'Not set' }}</td>
                    <td>{{ $p['target_profit'] !== null || ! $p['target'] ? money($p['profit']) : $p['bookings'].' bookings' }}</td>
                    <td>{{ $p['target'] ? ($p['target_profit'] !== null ? money($p['remaining_profit']) : $p['remaining_bookings'].' bookings') : '—' }}</td>
                    <td style="min-width:180px">
                        <span class="progress-track"><span @class(['progress-fill', 'fill-green' => $p['reached']]) style="width: {{ min(100, $p['percent']) }}%"></span></span>
                        <small class="muted">{{ $p['percent'] }}%</small>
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
