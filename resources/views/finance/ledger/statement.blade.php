@extends('layouts.app')
@section('title', 'Statement · '.$supplier->name)

@section('content')
    <x-page-header :title="$supplier->name" :crumbs="['Supplier ledger' => route('finance.ledger.index'), $supplier->name => null]">
        <x-button variant="secondary" icon="print" href="javascript:window.print()" data-no-bar>Print</x-button>
        <x-button variant="secondary" icon="file" :href="route('finance.ledger.pdf', ['supplier' => $supplier->id, 'from' => $from, 'to' => $to])" data-no-bar>PDF</x-button>
        <x-button variant="secondary" icon="download" :href="route('finance.ledger.excel', ['supplier' => $supplier->id, 'from' => $from, 'to' => $to])" data-no-bar>Excel</x-button>
        @perm('supplier_ledger', 'create')
            <x-button variant="secondary" icon="plus" :href="route('finance.ledger-adjustments.create', ['supplier' => $supplier->id])">Adjustment</x-button>
            <x-button icon="wallet" :href="route('finance.ledger-payments.create', ['supplier' => $supplier->id])">Record payment</x-button>
        @endperm
    </x-page-header>

    <x-card :flush="true" class="c-resource">
        <form method="GET" class="c-toolbar" data-no-guard>
            <label class="c-filter"><span>From</span><input type="date" name="from" value="{{ $from }}"></label>
            <label class="c-filter"><span>To</span><input type="date" name="to" value="{{ $to }}"></label>
            <x-button type="submit" variant="secondary" icon="filter">Show</x-button>
            <span class="muted" style="margin-left:auto">By currency: {{ collect($byCurrency)->map(fn ($v, $c) => money($v, $c, $c === 'PKR' ? 0 : 2))->implode(' · ') ?: '—' }}</span>
        </form>
        <div class="table-scroll" style="padding: 0 14px 14px">
            <table class="c-table" style="min-width: 960px">
                <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Description</th><th class="num">Original</th><th class="num">Owed</th><th class="num">Paid</th><th class="num">Balance</th></tr></thead>
                <tbody class="stagger-rows">
                    <tr><td>{{ fmt_date($from) }}</td><td colspan="6"><strong>Opening balance</strong></td><td class="num"><strong>{{ money($statement['opening']) }}</strong></td></tr>
                    @forelse ($statement['lines'] as $line)
                        <tr>
                            <td class="nowrap">{{ fmt_date($line['date']) }}</td>
                            <td>{{ $line['type'] }}</td>
                            <td>@if ($line['booking_id'])<a class="table-link" href="{{ route('sales.bookings.show', $line['booking_id']) }}">{{ $line['reference'] }}</a>@else{{ $line['reference'] }}@endif</td>
                            <td class="muted">{{ $line['description'] }}</td>
                            <td class="num muted">{{ $line['original'] }}</td>
                            <td class="num">{{ (float) $line['debit'] ? money($line['debit']) : '' }}</td>
                            <td class="num">{{ (float) $line['credit'] ? money($line['credit']) : '' }}</td>
                            <td class="num odometer">{{ money($line['balance']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="muted">No movements in this period.</td></tr>
                    @endforelse
                    <tr><td>{{ fmt_date($to) }}</td><td colspan="6"><strong>Closing balance</strong></td><td class="num"><strong>{{ money($statement['closing']) }}</strong></td></tr>
                </tbody>
            </table>
        </div>
    </x-card>

    <div class="grid-2 mt no-print">
        <x-card title="Payments" :flush="true">
            <x-table :rows="$payments" empty="No supplier payments" minWidth="480">
                <x-slot:head><x-th>Date</x-th><x-th numeric>Amount</x-th><x-th>Reference</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
                @foreach ($payments as $payment)
                    <tr>
                        <td>{{ fmt_date($payment->paid_on) }}</td>
                        <td class="num">{{ money($payment->amount, $payment->currency) }}</td>
                        <td>{{ $payment->reference ?: '—' }}@if ($payment->bookings->isNotEmpty())<small class="c-cell-note">{{ $payment->bookings->pluck('invoice_no')->implode(', ') }}</small>@endif</td>
                        <td><div class="c-row-actions">
                            @perm('supplier_ledger', 'edit')<a class="secondary-button" href="{{ route('finance.ledger-payments.edit', $payment->id) }}">Edit</a>@endperm
                            @perm('supplier_ledger', 'delete')<a class="secondary-button is-danger" href="{{ route('finance.ledger-payments.delete', $payment->id) }}">Delete</a>@endperm
                        </div></td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
        <x-card title="Adjustments" :flush="true">
            <x-table :rows="$adjustments" empty="No adjustments" minWidth="480">
                <x-slot:head><x-th>Date</x-th><x-th>Kind</x-th><x-th numeric>Amount</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
                @foreach ($adjustments as $adjustment)
                    <tr>
                        <td>{{ fmt_date($adjustment->adjusted_on) }}</td>
                        <td>{{ $adjustment->kindLabel() }}<small class="c-cell-note">{{ $adjustment->direction->label() }}</small></td>
                        <td class="num">{{ money($adjustment->amount, $adjustment->currency) }}</td>
                        <td><div class="c-row-actions">
                            @perm('supplier_ledger', 'edit')<a class="secondary-button" href="{{ route('finance.ledger-adjustments.edit', $adjustment->id) }}">Edit</a>@endperm
                            @perm('supplier_ledger', 'delete')<a class="secondary-button is-danger" href="{{ route('finance.ledger-adjustments.delete', $adjustment->id) }}">Delete</a>@endperm
                        </div></td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
    </div>
@endsection
