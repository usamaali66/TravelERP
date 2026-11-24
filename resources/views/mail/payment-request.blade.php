@extends('mail.layout')

@section('body')
    <p>Dear {{ $booking->customer_name }},</p>
    <p>Please pay <strong>{{ money($amount) }}</strong> for booking <strong>{{ $booking->invoice_no }}</strong> ({{ $booking->route() }}, departing {{ fmt_date($booking->departure_date) }}).</p>
    @if ($note)
        <p style="white-space:pre-line;">{{ $note }}</p>
    @endif
    <p><strong>How to pay:</strong> {{ lookup_label('payment_methods', $method) }}</p>
    @if ($link)
        <p style="text-align:center;margin:24px 0;">
            <a href="{{ $link }}" style="display:inline-block;background:#2f6fed;color:#ffffff;text-decoration:none;font-weight:700;padding:13px 22px;border-radius:12px;">Pay now</a>
        </p>
        <p style="font-size:13px;color:#5b6b86;">Or copy this link: {{ $link }}</p>
    @endif
    @if ($bankDetails !== '')
        <table role="presentation" width="100%" cellpadding="12" cellspacing="0" style="background:#f2f7fe;border-radius:14px;font-size:14px;">
            <tr><td style="white-space:pre-line;">{{ $bankDetails }}</td></tr>
        </table>
        <p style="font-size:13px;color:#5b6b86;">Please use <strong>{{ $booking->invoice_no }}</strong> as the payment reference.</p>
    @endif
    <p>Kind regards,<br>{{ setting('company_name', 'Your Flight Hub Ltd') }}</p>
@endsection
