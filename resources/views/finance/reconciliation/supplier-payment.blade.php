@extends('layouts.app')
@section('title', 'Supplier payment')

@section('content')
    <x-page-header title="Supplier payment" :crumbs="['Bank reconciliation' => route('finance.reconciliation.index'), 'Supplier payment' => null]" />

    <x-card subtitle="Record a payment to a supplier from a company bank account. It comes off that bank's balance and goes into the supplier's ledger.">
        <form method="POST" action="{{ route('finance.bank-supplier-payments.store') }}" class="c-form">
            @csrf
            <div class="c-form-grid">
                <x-form.select name="bank_account_id" label="Select bank" :options="$accounts->all()" :value="$selected" :required="true" />
                <x-form.select name="supplier_id" label="Select supplier" :options="$suppliers->all()" :required="true" />
                <x-form.money name="amount" label="Payment amount" :required="true" min="0.01" hint="In the currency of the bank you pick." />
                <x-form.date name="paid_on" label="Payment date" :value="company_today()" :required="true" :max="company_today()->toDateString()" />
                <x-form.input name="reference" label="Payment reference" :full="true" maxlength="120" />
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('finance.reconciliation.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">Submit payment</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
