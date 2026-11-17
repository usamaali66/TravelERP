@extends('layouts.app')
@section('title', ($payment->exists ? 'Edit' : 'Record').' supplier payment')

@section('content')
    <x-page-header :title="($payment->exists ? 'Edit' : 'Record').' supplier payment'" :crumbs="['Supplier ledger' => route('finance.ledger.index'), $supplier->name => route('finance.ledger.statement', $supplier->id), 'Payment' => null]" />

    <x-card :subtitle="'Money paid to '.$supplier->name.'. Other currencies use the rate on the payment date.'">
        <form method="POST" action="{{ $payment->exists ? route('finance.ledger-payments.update', $payment->id) : route('finance.ledger-payments.store') }}" class="c-form">
            @csrf
            @if ($payment->exists) @method('PUT') @endif
            <input type="hidden" name="supplier_id" value="{{ $supplier->id }}">
            <div class="c-form-grid cols-3">
                <x-form.date name="paid_on" label="Date" :value="$payment->paid_on" :required="true" />
                <x-form.money name="amount" label="Amount" :value="$payment->amount" :required="true" />
                <x-form.select name="currency" label="Currency" :options="array_combine($currencies, $currencies)" :value="$payment->currency" :required="true" :placeholder="false" />
                <x-form.select name="method" label="Method" :options="$methods" :value="$payment->method" placeholder="Not specified" />
                <x-form.input name="reference" label="Reference" :value="$payment->reference" />
                <x-form.input name="note" label="Note" :value="$payment->note" />
            </div>
            @if ($bookings->isNotEmpty())
                <fieldset class="mt">
                    <legend>Bookings this payment settles (optional)</legend>
                    <div class="check-grid">
                        @foreach ($bookings as $booking)
                            <label class="check-row"><input type="checkbox" name="bookings[]" value="{{ $booking->id }}" @checked(in_array($booking->id, old('bookings', $selected)))><span>{{ $booking->invoice_no }} · {{ money($booking->supplier_cost_amount, $booking->supplier_cost_currency) }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            @endif
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('finance.ledger.statement', $supplier->id)">Cancel</x-button>
                    <x-button type="submit" icon="check">Save payment</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
