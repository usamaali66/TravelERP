@extends('layouts.app')
@section('title', 'Set a target')

@section('content')
    <x-page-header title="Set a target" :crumbs="['Targets' => route('sales.targets.index'), 'New' => null]" />

    <x-card subtitle="A new target adds a history row. Earlier months keep being judged against the target that was in force then.">
        <form method="POST" action="{{ route('sales.targets.store') }}" class="c-form">
            @csrf
            <div class="c-form-grid">
                <x-form.select name="user_id" label="Agent" :options="$agents->all()" :value="$selected" :required="true" />
                <x-form.date name="effective_from" type="month" label="From month" :value="company_today()->format('Y-m')" :required="true" />
                <x-form.input name="target_bookings" type="number" label="Bookings per month" min="0" step="1" hint="Fill one or both." />
                <x-form.money name="target_profit_gbp" label="Profit per month" currency="GBP" />
            </div>
            <div class="c-form-footer">
                <span>The agent is notified at {{ setting('target_alert_percent', 80) }}% once per month.</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('sales.targets.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">Save target</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
