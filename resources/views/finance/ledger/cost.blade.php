@extends('layouts.app')
@section('title', ($cost->exists ? 'Edit' : 'Add').' ticket cost')

@php($week = route('finance.ledger.weekly', ['week' => $cost->cost_date->toDateString()]))

@section('content')
    <x-page-header :title="($cost->exists ? 'Edit' : 'Add').' ticket cost'" :crumbs="['Supplier ledger' => route('finance.ledger.index'), 'Weekly ticket costs' => $week, 'Ticket cost' => null]" />

    @if ($cost->isPaid())
        <div class="alert alert-warning mb"><x-icon name="info" /><span>This cost is already paid, so it cannot be changed. Delete the supplier payment first; the cost is then unpaid again.</span></div>
    @endif

    <x-card subtitle="For tickets that are not on a booking. The cost of an issued booking is in the weekly list by itself; adding it here too would count it twice.">
        <form method="POST" action="{{ $cost->exists ? route('finance.ledger-costs.update', $cost->id) : route('finance.ledger-costs.store') }}" class="c-form">
            @csrf
            @if ($cost->exists) @method('PUT') @endif
            <div class="c-form-grid cols-3">
                <x-form.select name="supplier_id" label="Supplier" :options="$suppliers->all()" :value="$cost->supplier_id" :required="true" />
                <x-form.date name="cost_date" label="Date" :value="$cost->cost_date" :required="true" hint="Decides the week it is paid in." />
                <x-form.input name="ticket_ref" label="Ticket" :value="$cost->ticket_ref" :required="true" maxlength="120" placeholder="Ticket number or PNR" />
                <x-form.money name="amount" label="Ticket cost" :value="$cost->amount" :required="true" />
                <x-form.select name="currency" label="Currency" :options="array_combine($currencies, $currencies)" :value="$cost->currency" :required="true" :placeholder="false" />
                <x-form.input name="description" label="Description" :value="$cost->description" maxlength="500" />
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="$week">Cancel</x-button>
                    @unless ($cost->isPaid())
                        <x-button type="submit" icon="check">Save cost</x-button>
                    @endunless
                </div>
            </div>
        </form>
    </x-card>
@endsection
