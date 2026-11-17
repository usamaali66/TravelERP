@extends('layouts.app')
@section('title', 'Reconciliation report')

@section('content')
    <x-page-header title="Reconciliation report" :crumbs="['Bank reconciliation' => route('finance.reconciliation.index'), 'Report' => null]">
        <x-button variant="secondary" icon="download" :href="route('finance.reconciliation.report', ['from' => $from, 'to' => $to, 'format' => 'csv'])" data-no-bar>CSV</x-button>
        <x-button variant="secondary" icon="file" :href="route('finance.reconciliation.report-pdf', ['from' => $from, 'to' => $to])" data-no-bar>PDF</x-button>
    </x-page-header>

    <x-card>
        <form method="GET" class="c-toolbar" data-no-guard>
            <label class="c-filter"><span>From</span><input type="date" name="from" value="{{ $from }}"></label>
            <label class="c-filter"><span>To</span><input type="date" name="to" value="{{ $to }}"></label>
            <x-button type="submit" variant="secondary" icon="filter">Show</x-button>
        </form>
        <div class="grid-2">
            <div>
                <h3>Per payment method</h3>
                <table class="c-table mt"><thead><tr><th>Method</th><th class="num">Total</th><th class="num">Matched</th></tr></thead><tbody>
                    @foreach ($methods as $row)<tr><td>{{ $row['label'] }}</td><td class="num">{{ money($row['total']) }}</td><td class="num">{{ money($row['matched']) }}</td></tr>@endforeach
                </tbody></table>
            </div>
            <div>
                <h3>Per payment source</h3>
                <table class="c-table mt"><thead><tr><th>Source</th><th class="num">Total</th></tr></thead><tbody>
                    @foreach ($sources as $row)<tr><td>{{ $row['label'] }}</td><td class="num">{{ money($row['total']) }}</td></tr>@endforeach
                </tbody></table>
            </div>
        </div>
    </x-card>

    <div class="grid-2 mt">
        <x-card title="Unmatched receipts" :flush="true">
            <x-table :rows="$receipts" empty="None" minWidth="420">
                <x-slot:head><x-th>Date</x-th><x-th>Booking</x-th><x-th numeric>GBP</x-th></x-slot:head>
                @foreach ($receipts as $payment)<tr><td>{{ fmt_date($payment->paid_at) }}</td><td>{{ $payment->booking?->invoice_no }}</td><td class="num">{{ money($payment->amount_gbp) }}</td></tr>@endforeach
            </x-table>
        </x-card>
        <x-card title="Unmatched and disputed statement lines" :flush="true">
            <x-table :rows="$lines" empty="None" minWidth="420">
                <x-slot:head><x-th>Date</x-th><x-th>Description</x-th><x-th numeric>Amount</x-th><x-th>Status</x-th></x-slot:head>
                @foreach ($lines as $line)<tr><td>{{ fmt_date($line->line_date) }}</td><td>{{ $line->description }}</td><td class="num">{{ money($line->amount, $line->account?->currency ?? 'GBP') }}</td><td><x-badge :status="$line->status->badge()">{{ $line->status->label() }}</x-badge></td></tr>@endforeach
            </x-table>
        </x-card>
    </div>
@endsection
