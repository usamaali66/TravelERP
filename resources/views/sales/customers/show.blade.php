@extends('layouts.app')
@section('title', $customer->name)

@section('content')
    <x-page-header :title="$customer->displayName()" :crumbs="['Customers' => route('sales.customers.index'), $customer->name => null]">
        @perm('customer', 'edit')
            <x-button icon="edit" :href="route('sales.customers.edit', $customer->id)">Edit</x-button>
        @endperm
    </x-page-header>

    <div class="grid-side">
        <x-card title="Customer history" :subtitle="$history->count().' '.\Illuminate\Support\Str::plural('file', $history->count()).', oldest first'">
            @include('sales.customers.history', ['history' => $history, 'canOpen' => $canOpen])
        </x-card>

        <x-card anim="slide-left">
            <dl class="c-details" style="grid-template-columns: 1fr; margin-top: 0">
                <div><dt>Name</dt><dd>{{ $customer->displayName() }}</dd></div>
                <div><dt>Phone</dt><dd>{{ $customer->phone ?: '—' }}</dd></div>
                <div><dt>E-mail</dt><dd>{{ $customer->email ?: '—' }}</dd></div>
                <div><dt>Post code</dt><dd>{{ $customer->post_code ?: '—' }}</dd></div>
                <div><dt>Customer since</dt><dd>{{ fmt_date($customer->created_at) }}</dd></div>
            </dl>
        </x-card>
    </div>
@endsection
