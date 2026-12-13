@extends('layouts.app')
@section('title', ($payment->exists ? 'Edit payment' : 'Add payment').' · '.$booking->invoice_no)

@section('content')
    <x-page-header :title="$payment->exists ? 'Edit payment' : 'Add payment'"
        :crumbs="['Bookings' => route('sales.bookings.index'), $booking->invoice_no => route('sales.bookings.show', $booking->id), ($payment->exists ? 'Edit payment' : 'Add payment') => null]" />

    <div class="grid-side">
        <x-card subtitle="Record money that has already arrived. The customer gets an e-mail receipt automatically.">
            <form method="POST" action="{{ $payment->exists ? route('sales.payments.update', $payment->id) : route('sales.payments.store', $booking->id) }}" class="c-form" id="payment-form" enctype="multipart/form-data" data-method-source='@json($methodSource)'>
                @csrf
                @if ($payment->exists)
                    @method('PUT')
                @endif
                <div class="c-form-grid cols-3">
                    <x-form.money name="amount" label="Amount" :value="$payment->amount" :required="true" />
                    <x-form.select name="currency" label="Currency" :options="array_combine($currencies, $currencies)" :value="$payment->currency" :required="true" :placeholder="false" hint="Other currencies use the rate on the payment date." />
                    <x-form.date name="paid_at" label="Payment date" :value="$payment->paid_at" :required="true" :max="company_today()->toDateString()" />
                    <x-form.select name="method" label="Method" :options="$methods" :value="$payment->method" :required="true" data-method />
                    <x-form.select name="source" label="Source" :options="$sources" :value="$payment->source" :required="true" data-source hint="Where the money came from." />
                    <x-form.input name="reference" label="Reference" :value="$payment->reference" hint="Teya / PayPal transaction id" maxlength="120" />
                    <x-form.textarea name="note" label="Note" :value="$payment->note" :rows="2" />
                    @php($receipt = $payment->exists ? $payment->documents()->where('category', 'payment_receipt')->latest('id')->first() : null)
                    <x-form.file name="receipt_file" label="Payment receipt" :accept="collect(\App\Services\Documents\DocumentService::RECEIPT_TYPES)->map(fn ($type) => '.'.$type)->implode(',')"
                        :hint="($receipt ? 'Current: '.$receipt->original_name.'. A new file replaces it. ' : '').'PDF, Word (DOC, DOCX) or any image (JPG, PNG, WEBP, GIF, HEIC …) · up to '.setting('upload_max_mb', 10).' MB'" />
                </div>
                <div class="c-form-footer">
                    <span><b class="required-star">*</b> Required</span>
                    <div class="row">
                        <x-button variant="secondary" :href="route('sales.bookings.show', $booking->id).'#tab-payments'">Cancel</x-button>
                        <x-button type="submit" icon="check">{{ $payment->exists ? 'Save payment' : 'Record payment' }}</x-button>
                    </div>
                </div>
            </form>
        </x-card>

        <x-card anim="slide-left">
            <dl class="c-details" style="grid-template-columns: 1fr; margin-top: 0">
                <div><dt>Booking</dt><dd><strong>{{ $booking->invoice_no }}</strong> · {{ $booking->customer_name }}</dd></div>
                <div><dt>Sale price</dt><dd>{{ money($booking->sale_price) }}</dd></div>
                <div><dt>Received so far</dt><dd>{{ money($booking->received_total) }}</dd></div>
                <div><dt>Remaining</dt><dd><strong>{{ money($booking->remaining) }}</strong></dd></div>
            </dl>
        </x-card>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var form = document.getElementById('payment-form');
            var map = JSON.parse(form.getAttribute('data-method-source'));
            var method = form.querySelector('[data-method]');
            var source = form.querySelector('[data-source]');
            method.addEventListener('change', function () { if (map[method.value]) { source.value = map[method.value]; } });
        })();
    </script>
@endpush
