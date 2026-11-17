@extends('layouts.app')
@section('title', 'Security deposit · '.$deposit->user?->name)

@section('content')
    <x-page-header :title="'Security deposit · '.$deposit->user?->name" :crumbs="['Securities' => route('people.securities.index'), (string) $deposit->user?->name => null]" />

    <div class="grid-side">
        <x-card title="Entries" :flush="true" class="c-resource">
            <x-table :rows="$entries" empty="No entries yet" emptyText="Each salary slip withholds the monthly amount." minWidth="560">
                <x-slot:head><x-th>Month / date</x-th><x-th>Kind</x-th><x-th numeric>Amount</x-th><x-th>Cleared</x-th><x-th>Note</x-th></x-slot:head>
                @foreach ($entries as $entry)
                    <tr>
                        <td>{{ $entry->year ? \Illuminate\Support\Carbon::create($entry->year, $entry->month, 1)->format('M Y') : fmt_date($entry->created_at) }}</td>
                        <td><x-badge :status="$entry->kind === 'payback' ? 'info' : 'neutral'">{{ $entry->kind === 'payback' ? 'Paid back' : 'Withheld' }}</x-badge></td>
                        <td class="num">{{ money($entry->amount, 'PKR', 0) }}</td>
                        <td>@if ($entry->kind === 'deduction'){{ $entry->is_cleared ? 'Yes' : ((float) $entry->cleared_amount > 0 ? money($entry->cleared_amount, 'PKR', 0) : 'No') }}@else — @endif</td>
                        <td class="muted">{{ $entry->note }}</td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>

        <x-card anim="slide-left">
            <dl class="c-details" style="grid-template-columns: 1fr; margin-top: 0">
                <div><dt>Balance</dt><dd><strong class="odometer">{{ money($deposit->balance, 'PKR', 0) }}</strong></dd></div>
                <div><dt>Paid back so far</dt><dd>{{ money($deposit->paid_total, 'PKR', 0) }}</dd></div>
                <div><dt>Months withheld</dt><dd>{{ $deposit->months_deducted }}</dd></div>
            </dl>
            @perm('security_deposit', 'update')
                <form method="POST" action="{{ route('people.securities.update', $deposit->id) }}" class="c-form">
                    @csrf
                    @method('PUT')
                    <x-form.money name="amount" label="Pay back" currency="PKR" :required="true" :hint="'Up to '.money($deposit->balance, 'PKR', 0).'. The oldest months are cleared first.'" />
                    <x-form.input name="note" label="Note" />
                    <x-button type="submit" icon="wallet">Pay back</x-button>
                </form>
            @endperm
        </x-card>
    </div>
@endsection
