@extends('layouts.app')
@section('title', 'Payment request · '.$booking->invoice_no)

@section('content')
    <x-page-header title="Send payment request" :crumbs="['Bookings' => route('sales.bookings.index'), $booking->invoice_no => route('sales.bookings.show', $booking->id), 'Payment request' => null]" />

    <x-card subtitle="A plain e-mail to {{ $booking->email }}. Paste a payment link you created outside the portal (for example a Teya link). For Bank Transfer the company bank details are added.">
        @if (! $hasBankDetails)
            <div class="alert alert-warning mb"><x-icon name="info" /><span>No bank details are set yet. Add them in Settings → Company so Bank Transfer requests include them.</span></div>
        @endif
        <form method="POST" action="{{ route('sales.payments.request-send', $booking->id) }}" class="c-form">
            @csrf
            <div class="c-form-grid">
                <x-form.select name="method" label="How to pay" :options="$methods" :value="$booking->payment_method" :required="true" />
                <x-form.money name="amount" label="Amount" currency="GBP" :value="$booking->remaining" :required="true" />
                <x-form.input name="link" type="url" label="Payment link" :full="true" placeholder="https://" hint="Optional." />
                <x-form.textarea name="message" label="Message" :rows="4" />
            </div>
            <div class="c-form-footer">
                <span>No payment provider is contacted.</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('sales.bookings.show', $booking->id).'#tab-payments'">Cancel</x-button>
                    <x-button type="submit" icon="send">Send request</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
