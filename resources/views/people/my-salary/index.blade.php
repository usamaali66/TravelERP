@extends('layouts.app')
@section('title', 'My salary')

@section('content')
    <x-page-header title="My salary" :crumbs="['My salary' => null]" />

    <x-card :flush="true" class="c-resource">
        <x-table :rows="collect($months)" empty="No months yet" minWidth="980">
            <x-slot:head><x-th>Month</x-th><x-th numeric>Total profit</x-th><x-th numeric>Basic salary</x-th><x-th numeric>Commission</x-th><x-th numeric>Bonus</x-th><x-th numeric>Fines</x-th><x-th numeric>Deductions</x-th><x-th numeric>Net PKR</x-th><x-th numeric>Net GBP</x-th><x-th><span class="sr-only">Open</span></x-th></x-slot:head>
            @foreach ($months as $row)
                @php($slip = $row['slip'])
                @php($live = $row['live'])
                <tr>
                    <td><strong>{{ $row['label'] }}</strong>@if ($live)<small class="c-cell-note">Live · Slip not generated yet</small>@endif</td>
                    <td class="num">{{ money($row['profit']) }}</td>
                    <td class="num">{{ money($slip ? $slip->basic_salary : $user->basic_salary, 'PKR', 0) }}</td>
                    @if ($slip)
                        <td class="num">{{ money($slip->amountOf('commission'), 'PKR', 0) }}</td>
                        <td class="num">{{ money(\App\Support\Money::add($slip->amountOf('profit_bonus'), $slip->amountOf('other_bonus')), 'PKR', 0) }}</td>
                        <td class="num">{{ money(\App\Support\Money::sub($slip->amountOf('fines'), $slip->amountOf('fine_relief')), 'PKR', 0) }}</td>
                        <td class="num">{{ money($slip->total_out, 'PKR', 0) }}</td>
                        <td class="num"><strong>{{ money($slip->net_pkr, 'PKR', 0) }}</strong></td>
                        <td class="num">{{ $slip->net_gbp !== null ? money($slip->net_gbp) : '—' }}</td>
                        <td><div class="c-row-actions">
                            <a class="secondary-button" href="{{ route('people.my-salary.show', $slip->id) }}">Open</a>
                            <a class="secondary-button" href="{{ route('people.my-salary.print', $slip->id) }}" data-no-bar>PDF</a>
                        </div></td>
                    @elseif ($live)
                        <td class="num muted">—</td>
                        <td class="num muted">—</td>
                        <td class="num">{{ money(\App\Support\Money::sub($live['fines_total'], $live['fine_relief_total']), 'PKR', 0) }}</td>
                        <td class="num">{{ money($live['total_out'], 'PKR', 0) }}</td>
                        <td class="num"><strong>{{ money($live['net'], 'PKR', 0) }}</strong></td>
                        <td class="num">{{ $live['net_gbp'] !== null ? money($live['net_gbp']) : '—' }}</td>
                        <td></td>
                    @else
                        <td colspan="6" class="muted">Slip not generated yet</td>
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </x-table>
    </x-card>

    @foreach (collect($months)->whereNotNull('live') as $row)
        @php($live = $row['live'])
        <div class="grid-side mt">
            <x-card :title="'Fines · '.$row['label']" :flush="$live['penalties']->isNotEmpty()"
                :subtitle="$live['penalties']->isEmpty() ? 'No fines this month.' : 'A fine is taken off your salary the moment it is added; relief is added back.'">
                @if ($live['penalties']->isNotEmpty())
                    <div class="table-scroll c-table-scroll">
                        <table class="c-table">
                            <thead><tr><th>Date</th><th>Reason</th><th class="num">Fine</th><th class="num">Relief</th><th class="num">Charged</th></tr></thead>
                            <tbody>
                                @foreach ($live['penalties'] as $penalty)
                                    <tr>
                                        <td class="nowrap">{{ fmt_date($penalty->penalty_date) }}</td>
                                        <td>{{ $penalty->rule?->name ?? $penalty->reason ?? '—' }}</td>
                                        <td class="num">{{ money($penalty->amount, $penalty->currency, 0) }}</td>
                                        <td class="num">{{ $penalty->hasRelief() ? money($penalty->relief_amount, $penalty->currency, 0) : '—' }}</td>
                                        <td class="num"><strong>{{ money($penalty->netAmount(), $penalty->currency, 0) }}</strong></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
            <div>
                @include('people.salaries.slip', ['title' => $row['label'].' so far', 'lines' => $live['lines'], 'totalIn' => $live['total_in'], 'totalOut' => $live['total_out'], 'net' => $live['net'], 'netGbp' => $live['net_gbp']])
                <p class="muted mt">Commission, bonus and absent days are added when the slip is generated.</p>
            </div>
        </div>
    @endforeach
@endsection
