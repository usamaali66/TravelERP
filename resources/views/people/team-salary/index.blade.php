@extends('layouts.app')
@section('title', 'Team salary')

@section('content')
    <x-page-header title="Team salary" :crumbs="['Team salary' => null]" />

    <x-card :flush="true" class="c-resource">
        <form method="GET" class="c-toolbar" data-no-guard>
            <label class="c-filter"><span>Month</span><input type="month" name="month" value="{{ $month }}"></label>
            <x-button type="submit" variant="secondary" icon="refresh">Show</x-button>
            <span class="muted" style="margin-left:auto">{{ $label }} · read-only</span>
        </form>
        <x-table :rows="$rows" empty="No team members" minWidth="900">
            <x-slot:head><x-th>Agent</x-th><x-th numeric>Total profit</x-th><x-th numeric>Basic salary</x-th><x-th numeric>Commission</x-th><x-th numeric>Bonus</x-th><x-th numeric>Deductions</x-th><x-th numeric>Net PKR</x-th><x-th numeric>Net GBP</x-th></x-slot:head>
            @foreach ($rows as $row)
                @php($slip = $row['slip'])
                <tr>
                    <td><strong>{{ $row['person']->name }}</strong></td>
                    <td class="num">{{ money($row['profit']) }}</td>
                    <td class="num">{{ money($row['basic'], 'PKR', 0) }}</td>
                    @if ($slip)
                        <td class="num">{{ money($slip->amountOf('commission'), 'PKR', 0) }}</td>
                        <td class="num">{{ money(\App\Support\Money::add($slip->amountOf('profit_bonus'), $slip->amountOf('other_bonus')), 'PKR', 0) }}</td>
                        <td class="num">{{ money($slip->total_out, 'PKR', 0) }}</td>
                        <td class="num"><strong>{{ money($slip->net_pkr, 'PKR', 0) }}</strong></td>
                        <td class="num">{{ $slip->net_gbp !== null ? money($slip->net_gbp) : '—' }}</td>
                    @else
                        <td colspan="5" class="muted">Slip not generated yet</td>
                    @endif
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
