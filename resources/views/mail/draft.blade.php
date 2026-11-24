@extends('mail.layout')

@section('body')
    <p>Dear {{ $booking->customer_name }},</p>
    <p>Please find the <strong>{{ $draft->type->name }}</strong> ({{ $draft->draft_no }}) for booking <strong>{{ $booking->invoice_no }}</strong> ({{ $booking->route() }}).</p>
    @include('sales.drafts.values', ['draft' => $draft, 'mail' => true])
    @if ($draft->notes)
        <p style="white-space:pre-line;">{{ $draft->notes }}</p>
    @endif
    <p>Kind regards,<br>{{ setting('company_name', 'Your Flight Hub Ltd') }}</p>
@endsection
