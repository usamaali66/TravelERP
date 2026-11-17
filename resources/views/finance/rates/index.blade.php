@extends('layouts.app')
@section('title', 'Exchange rates')

@section('content')
    <x-page-header title="Exchange rates" :crumbs="['Exchange rates' => null]">
        @perm('exchange_rate', 'create')
            <x-button icon="plus" :href="route('finance.rates.create')">Add rate</x-button>
        @endperm
    </x-page-header>

    <div class="alert alert-info mb">
        <x-icon name="info" />
        <span>Rates are typed by hand: "1 unit of the currency = X GBP". A correction is a new row; old rows are never changed, and a booking keeps the rate it was saved with.</span>
    </div>

    <div class="order-summary-grid" data-anim-stagger>
        @foreach ($currencies as $currency)
            @php($rate = $current[$currency->code])
            <a class="order-summary-card stat-card {{ $rate === null ? 'red' : 'blue' }}" href="{{ route('finance.rates.index', ['currency' => $currency->code]) }}">
                <span><x-icon name="exchange" /></span>
                <div>
                    <small>{{ $currency->code }} · {{ $currency->name }}</small>
                    <strong class="split-flap">{{ $currency->is_base ? '1' : ($rate === null ? 'No rate' : rtrim(rtrim($rate, '0'), '.')) }}</strong>
                    <em>{{ $currency->is_base ? 'Base currency' : ($rate === null ? 'Add a rate before using it' : 'GBP per 1 '.$currency->code) }}</em>
                </div>
            </a>
        @endforeach
    </div>

    <div class="grid-side">
        <x-card title="History" :flush="true" class="c-resource">
            <x-slot:actions>
                @if (request('currency'))
                    <a class="text-link" href="{{ route('finance.rates.index') }}">Show all currencies</a>
                @endif
            </x-slot:actions>
            <x-table :rows="$history" empty="No rates yet" emptyText="Add the first PKR and USD rates so bookings and salaries can be converted." minWidth="620">
                <x-slot:head>
                    <x-th>Currency</x-th>
                    <x-th numeric>1 unit = GBP</x-th>
                    <x-th>Effective from</x-th>
                    <x-th>Note</x-th>
                    <x-th>Set by</x-th>
                </x-slot:head>
                @foreach ($history as $rate)
                    <tr>
                        <td><strong>{{ $rate->currency_code }}</strong></td>
                        <td class="num">{{ rtrim(rtrim((string) $rate->rate_to_gbp, '0'), '.') }}</td>
                        <td>{{ fmt_date($rate->effective_date) }}</td>
                        <td class="muted">{{ $rate->note ?: '—' }}</td>
                        <td>{{ $rate->setter?->name ?? '—' }} <small class="muted">{{ fmt_datetime($rate->created_at) }}</small></td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>

        @perm('exchange_rate', 'create')
            <x-card title="Add a currency" subtitle="GBP, PKR and USD are built in.">
                <form method="POST" action="{{ route('finance.rates.currency') }}" class="c-form">
                    @csrf
                    <div class="c-form-grid" style="grid-template-columns: 1fr">
                        <x-form.input name="code" label="Code" :required="true" maxlength="3" placeholder="EUR" />
                        <x-form.input name="name" label="Name" :required="true" placeholder="Euro" />
                        <x-form.input name="symbol" label="Symbol" maxlength="8" placeholder="€" />
                    </div>
                    <x-button type="submit" variant="secondary" icon="plus">Add currency</x-button>
                </form>
            </x-card>
        @endperm
    </div>
@endsection
