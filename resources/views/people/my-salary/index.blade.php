@extends('layouts.app')
@section('title', 'My salary')

@section('content')
    <x-page-header title="My salary" :crumbs="['My salary' => null]" />

    <x-card :flush="true" class="c-resource">
        <x-table :rows="collect($months)" empty="No months yet" minWidth="860">
            <x-slot:head><x-th>Month</x-th><x-th numeric>Total profit</x-th><x-th numeric>Basic salary</x-th><x-th numeric>Commission</x-th><x-th numeric>Bonus</x-th><x-th numeric>Deductions</x-th><x-th numeric>Net PKR</x-th><x-th numeric>Net GBP</x-th><x-th><span class="sr-only">Open</span></x-th></x-slot:head>
            @foreach ($months as $row)
                @php($slip = $row['slip'])
                <tr>
                    <td><strong>{{ $row['label'] }}</strong>@if ($row['current'])<small class="c-cell-note">Live</small>@endif</td>
                    <td class="num">{{ money($row['profit']) }}</td>
                    <td class="num">{{ money($slip ? $slip->basic_salary : $user->basic_salary, 'PKR', 0) }}</td>
                    @if ($slip)
                        <td class="num">{{ money($slip->amountOf('commission'), 'PKR', 0) }}</td>
                        <td class="num">{{ money(\App\Support\Money::add($slip->amountOf('profit_bonus'), $slip->amountOf('other_bonus')), 'PKR', 0) }}</td>
                        <td class="num">{{ money($slip->total_out, 'PKR', 0) }}</td>
                        <td class="num"><strong>{{ money($slip->net_pkr, 'PKR', 0) }}</strong></td>
                        <td class="num">{{ $slip->net_gbp !== null ? money($slip->net_gbp) : '—' }}</td>
                        <td><a class="secondary-button" href="{{ route('people.my-salary.show', $slip->id) }}">Open</a></td>
                    @else
                        <td colspan="5" class="muted">Slip not generated yet</td>
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
