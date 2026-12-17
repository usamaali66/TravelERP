@extends('layouts.app')
@section('title', 'Performance · '.$agent->name)

@section('content')
    <x-page-header :title="$agent->name" :crumbs="['Performance' => route('sales.performance.index'), $agent->name => null]">
        @perm('target', 'create')
            <x-button icon="target" :href="route('sales.targets.create', ['agent' => $agent->id])">Set target</x-button>
        @endperm
    </x-page-header>

    <div class="order-summary-grid" data-anim-stagger>
        <x-stat-card label="Issued bookings this month" :value="$figures['bookings']" icon="plane" />
        <x-stat-card label="Profit this month" :value="$figures['profit']" icon="coins" :decimals="2" prefix="GBP " tone="success" />
        <x-stat-card label="Conversion" :value="$figures['conversion']" icon="refresh" :decimals="1" suffix="%" />
        <x-stat-card label="Calls missed" :value="$figures['followups_missed']" icon="phone" tone="danger" />
    </div>

    @include('partials.target-strip', ['target' => $progress])

    <x-card class="mt" title="Profit this month (running total)">
        <x-chart id="agent-graph" type="line" currency="GBP" :labels="$graph['labels']" summary="Profit this month"
            :datasets="array_values(array_filter([
                ['label' => 'Profit', 'data' => $graph['values'], 'tone' => 'primary', 'fill' => true],
                array_filter($graph['target']) ? ['label' => 'Target', 'data' => $graph['target'], 'tone' => 'target'] : null,
            ]))" />
    </x-card>

    <div class="grid-2 mt">
        <x-card title="Target history">
            <x-table :rows="$history" empty="No targets yet" minWidth="420">
                <x-slot:head><x-th>From</x-th><x-th numeric>Bookings</x-th><x-th numeric>Profit</x-th><x-th>Set by</x-th></x-slot:head>
                @foreach ($history as $row)
                    <tr><td>{{ $row->effective_from->format('M Y') }}</td><td class="num">{{ $row->target_bookings ?? '—' }}</td><td class="num">{{ $row->target_profit_gbp !== null ? money($row->target_profit_gbp) : '—' }}</td><td>{{ $row->setter?->name }}</td></tr>
                @endforeach
            </x-table>
        </x-card>
        <x-card title="Latest bookings">
            <x-table :rows="$bookings" empty="No bookings" minWidth="420">
                <x-slot:head><x-th>Invoice</x-th><x-th>Customer</x-th><x-th numeric>Profit</x-th></x-slot:head>
                @foreach ($bookings as $booking)
                    <tr><td><a class="table-link" href="{{ route('sales.bookings.show', $booking->id) }}">{{ $booking->invoice_no }}</a></td><td>{{ $booking->customer_name }}</td><td class="num">{{ money($booking->profit) }}</td></tr>
                @endforeach
            </x-table>
        </x-card>
    </div>
@endsection
