@extends('layouts.app')
@section('title', 'Payment request · '.$booking->invoice_no)

@section('content')
    <x-page-header title="Send payment request" :crumbs="['Bookings' => route('sales.bookings.index'), $booking->invoice_no => route('sales.bookings.show', $booking->id), 'Payment request' => null]" />

    <x-card title="How it works" class="mb">
        <ol class="how-steps">
            <li><strong>Choose how the customer pays.</strong> For a card payment, create the link in your card provider (for example Teya) and paste it below. For a bank transfer, the company bank details from Settings are added for you.</li>
            <li><strong>Send.</strong> {{ $booking->customer_name }} gets an e-mail with the invoice number, the amount and the link or bank details.</li>
            <li><strong>When the money arrives, press Add payment.</strong> The remaining amount goes down and the receipt is e-mailed. The portal cannot see the payment by itself.</li>
        </ol>
    </x-card>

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
                <span>Sending a request does not change the balance.</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('sales.bookings.show', $booking->id).'#tab-payments'">Cancel</x-button>
                    <x-button type="submit" icon="send">Send request</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
