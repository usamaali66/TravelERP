@extends('layouts.app')
@section('title', 'Add exchange rate')

@section('content')
    <x-page-header title="Add exchange rate" :crumbs="['Exchange rates' => route('finance.rates.index'), 'Add' => null]" />

    <x-card>
        <p class="c-section-copy" style="margin-top:0">Type how many GBP one unit of the currency is worth. Example: 1 PKR = 0.0028 GBP. To correct a mistake, add a new rate with the same date; the newest one wins.</p>
        <form method="POST" action="{{ route('finance.rates.store') }}" class="c-form">
            @csrf
            <div class="c-form-grid">
                <x-form.select name="currency_code" label="Currency" :options="$currencies->map(fn ($name, $code) => $code.' · '.$name)->all()" :value="$selected" :required="true" />
                <x-form.input name="rate_to_gbp" type="number" label="1 unit = GBP" :required="true" step="0.00000001" min="0.00000001" inputmode="decimal" />
                <x-form.date name="effective_date" label="Effective from" :value="company_today()" :required="true" />
                <x-form.input name="note" label="Note" maxlength="255" placeholder="Source of the rate" />
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('finance.rates.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">Add rate</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
