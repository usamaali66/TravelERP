@extends('layouts.app')
@section('title', 'New draft')

@section('content')
    <x-page-header title="New draft" :crumbs="['Booking drafts' => route('sales.drafts.index'), 'New' => null]" />

    <x-card subtitle="Choose the booking and the kind of draft. The next page is filled in from the booking.">
        @if ($bookings->isEmpty() || $types->isEmpty())
            <x-empty-state title="Nothing to draft yet" :text="$types->isEmpty() ? 'There is no active draft type. The Creator can add one under Draft types.' : 'Add a booking first; a draft always belongs to a booking.'" />
        @else
            <form method="GET" action="{{ route('sales.drafts.create') }}" class="c-form" data-no-guard>
                <div class="c-form-grid">
                    <x-form.select name="booking" label="Booking" :options="$bookings->all()" :value="$selected" :required="true" hint="Click the list and type the invoice number to jump to it." />
                    <x-form.select name="type" label="Draft" :options="$types->all()" :required="true" />
                </div>
                <div class="c-form-footer">
                    <span><b class="required-star">*</b> Required</span>
                    <div class="row">
                        <x-button variant="secondary" :href="route('sales.drafts.index')">Cancel</x-button>
                        <x-button type="submit" icon="arrow-right">Continue</x-button>
                    </div>
                </div>
            </form>
        @endif
    </x-card>
@endsection
