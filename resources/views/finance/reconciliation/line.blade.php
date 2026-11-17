@extends('layouts.app')
@section('title', 'Add statement line')

@section('content')
    <x-page-header title="Add statement line" :crumbs="['Bank reconciliation' => route('finance.reconciliation.index'), 'Manual line' => null]" />

    <x-card subtitle="Type a line from the bank statement by hand. Money in is positive, money out is negative.">
        <form method="POST" action="{{ route('finance.bank-lines.store') }}" class="c-form">
            @csrf
            <div class="c-form-grid">
                <x-form.select name="bank_account_id" label="Bank account" :options="$accounts->all()" :value="$selected" :required="true" />
                <x-form.date name="line_date" label="Date" :value="company_today()" :required="true" />
                <x-form.money name="amount" label="Amount" :required="true" min="-999999999" />
                <x-form.input name="reference" label="Reference" />
                <x-form.input name="description" label="Description" :full="true" />
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('finance.reconciliation.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">Add line</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
