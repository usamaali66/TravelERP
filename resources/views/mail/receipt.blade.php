@extends('mail.layout')

@section('body')
    <p>Dear {{ $booking->customer_name }},</p>
    <p>Thank you. We have received your payment for booking <strong>{{ $booking->invoice_no }}</strong> ({{ $booking->route() }}, departing {{ fmt_date($booking->departure_date) }}).</p>
    <table role="presentation" width="100%" cellpadding="8" cellspacing="0" style="background:#f2f7fe;border-radius:14px;font-size:14px;">
        <tr><td style="color:#5b6b86;">Amount received</td><td align="right"><strong>{{ money($payment->amount, $payment->currency) }}</strong></td></tr>
        <tr><td style="color:#5b6b86;">Method</td><td align="right">{{ lookup_label('payment_methods', $payment->method) }}</td></tr>
        <tr><td style="color:#5b6b86;">Source</td><td align="right">{{ lookup_label('payment_sources', $payment->source) }}</td></tr>
        <tr><td style="color:#5b6b86;">Date</td><td align="right">{{ fmt_date($payment->paid_at) }}</td></tr>
        <tr><td style="color:#5b6b86;">Amount remaining</td><td align="right"><strong>{{ money($booking->remaining) }}</strong></td></tr>
    </table>
    @if ((float) $booking->remaining > 0 && $booking->due_date)
        <p>The remaining balance is due by <strong>{{ fmt_date($booking->due_date) }}</strong>.</p>
    @endif
    <p>Kind regards,<br>{{ setting('company_name', 'Your Flight Hub Ltd') }}</p>
@endsection
