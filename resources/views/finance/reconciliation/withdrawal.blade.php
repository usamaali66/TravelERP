@extends('layouts.app')
@section('title', 'Withdraw money')

@section('content')
    <x-page-header title="Withdraw money" :crumbs="['Bank reconciliation' => route('finance.reconciliation.index'), 'Withdraw money' => null]" />

    <x-card subtitle="Record money taken out of a bank account. It comes off that account's balance.">
        <form method="POST" action="{{ route('finance.bank-withdrawals.store') }}" class="c-form">
            @csrf
            <div class="c-form-grid">
                <x-form.select name="bank_account_id" label="Bank account" :options="$accounts->all()" :value="$selected" :required="true" />
                <x-form.date name="line_date" label="Date" :value="company_today()" :required="true" :max="company_today()->toDateString()" />
                <x-form.money name="amount" label="Amount withdrawn" :required="true" min="0.01" />
                <x-form.input name="reference" label="Reference" maxlength="250" />
                <x-form.input name="description" label="What it was for" :full="true" maxlength="500" />
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('finance.reconciliation.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">Save withdrawal</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
