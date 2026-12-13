@extends('layouts.app')
@section('title', 'Statement · '.$supplier->name)

@section('content')
    <x-page-header :title="$supplier->name" :crumbs="['Supplier ledger' => route('finance.ledger.index'), $supplier->name => null]">
        <x-button variant="secondary" icon="print" href="javascript:window.print()" data-no-bar>Print</x-button>
        <x-button variant="secondary" icon="file" :href="route('finance.ledger.pdf', ['supplier' => $supplier->id, 'from' => $from, 'to' => $to])" data-no-bar>PDF</x-button>
        <x-button variant="secondary" icon="download" :href="route('finance.ledger.excel', ['supplier' => $supplier->id, 'from' => $from, 'to' => $to])" data-no-bar>Excel</x-button>
        @perm('supplier_ledger', 'create')
            <x-button variant="secondary" icon="plus" :href="route('finance.ledger-costs.create', ['supplier' => $supplier->id])">Ticket cost</x-button>
            <x-button variant="secondary" icon="plus" :href="route('finance.ledger-adjustments.create', ['supplier' => $supplier->id])">Adjustment</x-button>
            <x-button icon="wallet" :href="route('finance.ledger-payments.create', ['supplier' => $supplier->id])">Record payment</x-button>
        @endperm
    </x-page-header>

    <x-card :flush="true" class="c-resource">
        <form method="GET" class="c-toolbar" data-no-guard>
            @foreach (array_filter($filters) as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <label class="c-filter"><span>From</span><input type="date" name="from" value="{{ $from }}"></label>
            <label class="c-filter"><span>To</span><input type="date" name="to" value="{{ $to }}"></label>
            <x-button type="submit" variant="secondary" icon="filter">Show</x-button>
            <span class="muted" style="margin-left:auto">By currency: {{ collect($byCurrency)->map(fn ($v, $c) => money($v, $c, $c === 'PKR' ? 0 : 2))->implode(' · ') ?: '—' }}</span>
        </form>
        @error('items')
            <div class="alert alert-danger mb" role="alert"><x-icon name="alert" /><span>{{ $message }}</span></div>
        @enderror
        <form method="POST" action="{{ route('finance.ledger.statement-pay', $supplier->id) }}">
        @csrf
        <input type="hidden" name="from" value="{{ $from }}">
        <input type="hidden" name="to" value="{{ $to }}">
        {{-- Stops the Enter key in "Reference" from paying the first row. --}}
        <button type="submit" disabled hidden aria-hidden="true"></button>
        @perm('supplier_ledger', 'create')
            <div class="c-toolbar no-print">
                <label class="c-filter"><span>Paid on</span><input type="date" name="paid_on" value="{{ company_today()->toDateString() }}" required></label>
                <label class="c-filter"><span>Method</span>
                    <select name="method"><option value="">Not specified</option>
                        @foreach ($methods as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="c-filter"><span>Reference</span><input type="text" name="reference" maxlength="120" placeholder="Bank reference"></label>
                <span class="muted">Used by the Mark as paid buttons below.</span>
            </div>
        @endperm
        <div class="table-scroll" style="padding: 0 14px 14px">
            <table class="c-table statement-table" style="min-width: 960px">
                <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Description</th><th class="num">Original</th><th class="num">Owed</th><th class="num">Paid</th><th class="num">Balance</th><th class="no-print">Payment</th></tr></thead>
                <tbody class="stagger-rows">
                    <tr><td>{{ fmt_date($from) }}</td><td colspan="6"><strong>Opening balance</strong></td><td class="num"><strong>{{ money($statement['opening']) }}</strong></td><td class="no-print"></td></tr>
                    @forelse ($statement['lines'] as $line)
                        <tr @isset($line['pay_key']) id="line-{{ $line['pay_key'] }}-{{ $line['pay_id'] }}" @endisset>
                            <td class="nowrap">{{ fmt_date($line['date']) }}</td>
                            <td>{{ $line['type'] }}</td>
                            <td>@if ($line['booking_id'])<a class="table-link" href="{{ route('sales.bookings.show', $line['booking_id']) }}">{{ $line['reference'] }}</a>@else{{ $line['reference'] }}@endif</td>
                            <td class="muted">{{ $line['description'] }}</td>
                            <td class="num muted">{{ $line['original'] }}</td>
                            <td class="num">{{ (float) $line['debit'] ? money($line['debit']) : '' }}</td>
                            <td class="num">{{ (float) $line['credit'] ? money($line['credit']) : '' }}</td>
                            <td class="num odometer">{{ money($line['balance']) }}</td>
                            <td class="nowrap no-print">
                                @isset($line['pay_key'])
                                    @if ($line['payment'])
                                        {{-- The badge opens the payment, where it can be changed or deleted. --}}
                                        @if (auth()->user()->canDo('supplier_ledger', 'edit'))
                                            <a href="{{ route('finance.ledger-payments.edit', $line['payment']->id) }}" title="Open the payment"><x-badge status="green">Paid {{ fmt_date($line['payment']->paid_on) }}</x-badge></a>
                                        @else
                                            <x-badge status="green">Paid {{ fmt_date($line['payment']->paid_on) }}</x-badge>
                                        @endif
                                    @elseif ((float) $line['debit'] > 0)
                                        @perm('supplier_ledger', 'create')
                                            <button type="submit" class="secondary-button btn-sm" name="only" value="{{ $line['pay_key'] }}:{{ $line['pay_id'] }}" aria-label="Mark {{ $line['reference'] }} as paid">Mark as paid</button>
                                        @endperm
                                    @endif
                                @endisset
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="muted">No movements in this period.</td></tr>
                    @endforelse
                    <tr><td>{{ fmt_date($to) }}</td><td colspan="6"><strong>Closing balance</strong></td><td class="num"><strong>{{ money($statement['closing']) }}</strong></td><td class="no-print"></td></tr>
                </tbody>
            </table>
        </div>
        </form>
    </x-card>

    <div class="grid-2 mt no-print">
        <x-card title="Payments" :flush="true">
            @include('finance.ledger.date-filter', [
                'fromName' => 'pay_from', 'toName' => 'pay_to', 'from' => $filters['pay_from'], 'to' => $filters['pay_to'],
                'keep' => ['from' => $from, 'to' => $to, 'adj_from' => $filters['adj_from'], 'adj_to' => $filters['adj_to']],
                'clearUrl' => route('finance.ledger.statement', array_filter(['supplier' => $supplier->id, 'from' => $from, 'to' => $to, 'adj_from' => $filters['adj_from'], 'adj_to' => $filters['adj_to']])),
            ])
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
            @include('finance.ledger.date-filter', [
                'fromName' => 'adj_from', 'toName' => 'adj_to', 'from' => $filters['adj_from'], 'to' => $filters['adj_to'],
                'keep' => ['from' => $from, 'to' => $to, 'pay_from' => $filters['pay_from'], 'pay_to' => $filters['pay_to']],
                'clearUrl' => route('finance.ledger.statement', array_filter(['supplier' => $supplier->id, 'from' => $from, 'to' => $to, 'pay_from' => $filters['pay_from'], 'pay_to' => $filters['pay_to']])),
            ])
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
