@extends('layouts.app')
@section('title', ($adjustment->exists ? 'Edit' : 'Add').' adjustment')

@section('content')
    <x-page-header :title="($adjustment->exists ? 'Edit' : 'Add').' adjustment'" :crumbs="['Supplier ledger' => route('finance.ledger.index'), $supplier->name => route('finance.ledger.statement', $supplier->id), 'Adjustment' => null]" />

    <x-card subtitle="A refund or credit note usually lowers what is owed; a supplier penalty raises it.">
        <form method="POST" action="{{ $adjustment->exists ? route('finance.ledger-adjustments.update', $adjustment->id) : route('finance.ledger-adjustments.store') }}" class="c-form">
            @csrf
            @if ($adjustment->exists) @method('PUT') @endif
            <input type="hidden" name="supplier_id" value="{{ $supplier->id }}">
            <div class="c-form-grid cols-3">
                <x-form.select name="kind" label="Kind" :options="\App\Models\SupplierAdjustment::KINDS" :value="$adjustment->kind" :required="true" :placeholder="false" />
                <x-form.select name="direction" label="Effect" :options="collect(\App\Enums\AdjustmentDirection::cases())->mapWithKeys(fn ($d) => [$d->value => $d->label()])->all()" :value="$adjustment->direction" :required="true" :placeholder="false" />
                <x-form.date name="adjusted_on" label="Date" :value="$adjustment->adjusted_on" :required="true" />
                <x-form.money name="amount" label="Amount" :value="$adjustment->amount" :required="true" />
                <x-form.select name="currency" label="Currency" :options="array_combine($currencies, $currencies)" :value="$adjustment->currency" :required="true" :placeholder="false" />
                <x-form.select name="booking_id" label="Booking" :options="$bookings->all()" :value="$adjustment->booking_id" placeholder="No booking" />
                <x-form.textarea name="note" label="Note" :value="$adjustment->note" :rows="2" />
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('finance.ledger.statement', $supplier->id)">Cancel</x-button>
                    <x-button type="submit" icon="check">Save adjustment</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
