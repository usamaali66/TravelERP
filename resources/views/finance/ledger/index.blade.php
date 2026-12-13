@extends('layouts.app')
@section('title', 'Supplier ledger')

@section('content')
    <x-page-header title="Supplier ledger" :crumbs="['Supplier ledger' => null]">
        <x-button icon="calendar" :href="route('finance.ledger.weekly')">Weekly ticket costs</x-button>
    </x-page-header>

    <div class="order-summary-grid" data-anim-stagger>
        <x-stat-card label="Total left to pay" :value="$total" :decimals="2" prefix="GBP " icon="ledger" tone="warning" />
        <x-stat-card label="Suppliers" :value="$rows->count()" icon="truck" />
        <x-stat-card label="With a balance" :value="$rows->filter(fn ($r) => (float) $r['balance'] > 0)->count()" icon="alert" tone="danger" />
        <x-stat-card label="Owed in total" :value="\App\Support\Money::add('0', ...$rows->pluck('owed')->all())" :decimals="2" prefix="GBP " icon="coins" />
    </div>

    <x-card :flush="true" class="c-resource">
        @include('finance.ledger.date-filter', ['from' => $from, 'to' => $to, 'clearUrl' => route('finance.ledger.index')])
        <x-table :rows="$rows" empty="No suppliers yet" minWidth="900">
            <x-slot:head><x-th>Supplier</x-th><x-th numeric>Owed</x-th><x-th numeric>Paid</x-th><x-th numeric>Adjustments</x-th><x-th numeric>{{ $from || $to ? 'Balance for these dates (GBP)' : 'Balance left (GBP)' }}</x-th><x-th>By currency</x-th><x-th>Share</x-th></x-slot:head>
            @php($max = max(1, ...$rows->map(fn ($r) => abs((float) $r['balance']))->all() ?: [1]))
            @foreach ($rows as $row)
                <tr>
                    <td><a class="table-link" href="{{ route('finance.ledger.statement', $row['supplier']->id) }}">{{ $row['supplier']->name }}</a></td>
                    <td class="num">{{ money($row['owed']) }}</td>
                    <td class="num">{{ money($row['paid']) }}</td>
                    <td class="num">{{ money($row['adjustments']) }}</td>
                    <td class="num"><strong @class(['text-danger' => (float) $row['balance'] > 0])>{{ money($row['balance']) }}</strong></td>
                    <td class="muted">{{ collect($row['by_currency'])->map(fn ($v, $c) => money($v, $c, $c === 'PKR' ? 0 : 2))->implode(' · ') ?: '—' }}</td>
                    <td style="min-width:120px"><span class="progress-track"><span class="progress-fill" style="width: {{ abs((float) $row['balance']) / $max * 100 }}%"></span></span></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
