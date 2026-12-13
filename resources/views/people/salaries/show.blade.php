@extends('layouts.app')
@section('title', 'Salary slip · '.$salary->employeeName().' · '.$salary->periodLabel())

@section('content')
    <x-page-header :title="$salary->employeeName().' · '.$salary->periodLabel()"
        :crumbs="($own ?? false) ? ['My salary' => route('people.my-salary.index'), $salary->periodLabel() => null] : ['Salary slips' => route('people.salaries.index'), $salary->periodLabel() => null]">
        <x-button variant="secondary" icon="print" :href="route(($own ?? false) ? 'people.my-salary.print' : 'people.salaries.print', $salary->id)" data-no-bar>Print / PDF</x-button>
        @unless ($own ?? false)
            @perm('salary', 'delete')
                <x-button variant="danger" icon="trash" :href="route('people.salaries.delete', $salary->id)">Delete slip</x-button>
            @endperm
        @endunless
    </x-page-header>

    <div class="grid-side">
        @include('people.salaries.slip', [
            'lines' => $salary->lines->map(fn ($l) => ['kind' => $l->kind, 'code' => $l->code, 'label' => $l->label, 'amount' => (string) $l->amount, 'meta' => $l->meta ?? []])->all(),
            'totalIn' => (string) $salary->total_in, 'totalOut' => (string) $salary->total_out, 'net' => (string) $salary->net_pkr, 'netGbp' => $salary->net_gbp,
        ])
        <x-card anim="fade-up" id="slip-facts">
            <dl class="c-details" style="grid-template-columns: 1fr; margin-top: 0">
                <div><dt>Basic salary</dt><dd>{{ money($salary->basic_salary, 'PKR', 0) }}</dd></div>
                <div><dt>Working days</dt><dd>{{ $salary->working_days }} (daily rate {{ money($salary->daily_rate, 'PKR', 2) }})</dd></div>
                <div><dt>Total profit (shown, not paid)</dt><dd>{{ money($salary->total_profit_gbp) }}</dd></div>
                <div><dt>Reached {{ money(setting('profit_bonus_threshold_gbp', 500)) }} profit</dt><dd>{{ $salary->bonus_threshold_reached ? 'Yes' : 'No' }}</dd></div>
                <div><dt>PKR rate used</dt><dd>{{ $salary->pkr_rate_used !== null ? rtrim(rtrim((string) $salary->pkr_rate_used, '0'), '.') : '—' }}</dd></div>
                <div><dt>Generated</dt><dd>{{ fmt_datetime($salary->created_at) }}</dd></div>
            </dl>
        </x-card>
    </div>
@endsection

@push('scripts')
    @if (session('slip_saved') && $salary->bonus_threshold_reached)
        <script>YF.anim.sparkle(document.getElementById('slip-facts'));</script>
    @endif
@endpush
