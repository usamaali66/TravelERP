@extends('mail.layout')

@section('body')
    @php
        $paid = ! \App\Support\Money::isPositive($booking->remaining);
    @endphp
    <p style="margin:0 0 4px;text-align:center;color:#1d479f;font-size:22px;font-weight:bold;letter-spacing:2px;">PAYMENT RECEIPT</p>
    <p style="margin:0 0 20px;text-align:center;color:#5b6b86;font-size:13px;">No. {{ $booking->invoice_no }}-{{ $payment->id }} &middot; {{ fmt_date($payment->paid_at) }}</p>

    <p>Dear {{ $booking->customer_name }},</p>
    <p>Thank you. We have received your payment for booking <strong>{{ $booking->invoice_no }}</strong>.</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#1d479f;border-radius:14px;color:#ffffff;">
        <tr>
            <td style="padding:16px 20px;">
                <span style="font-size:11px;letter-spacing:1px;color:#b9d3ff;">AMOUNT RECEIVED</span><br>
                <strong style="font-size:26px;">{{ money($payment->amount, $payment->currency) }}</strong>
                @if ($payment->currency !== 'GBP')<br><span style="font-size:13px;">equals {{ money($payment->amount_gbp) }}</span>@endif
            </td>
            <td align="right" style="padding:16px 20px;">
                <span style="display:inline-block;border:2px solid #b9d3ff;border-radius:8px;padding:6px 12px;font-size:12px;font-weight:bold;letter-spacing:1px;">{{ $paid ? 'PAID IN FULL' : 'RECEIVED' }}</span>
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="9" cellspacing="0" style="margin-top:16px;font-size:14px;border:1px solid #dbe7f7;border-radius:12px;">
        <tr><td style="color:#5b6b86;">Payment method</td><td align="right">{{ lookup_label('payment_methods', $payment->method) }}</td></tr>
        @if ($payment->reference)
            <tr><td style="color:#5b6b86;border-top:1px solid #eef3fb;">Reference</td><td align="right" style="border-top:1px solid #eef3fb;">{{ $payment->reference }}</td></tr>
        @endif
        <tr><td style="color:#5b6b86;border-top:1px solid #eef3fb;">Route</td><td align="right" style="border-top:1px solid #eef3fb;">{{ $booking->departure_airport }} to {{ $booking->destination }}</td></tr>
        <tr><td style="color:#5b6b86;border-top:1px solid #eef3fb;">Travel dates</td><td align="right" style="border-top:1px solid #eef3fb;">{{ fmt_date($booking->departure_date) }}@if ($booking->return_date) – {{ fmt_date($booking->return_date) }}@endif</td></tr>
        @if ($booking->pnr)
            <tr><td style="color:#5b6b86;border-top:1px solid #eef3fb;">Booking confirmation</td><td align="right" style="border-top:1px solid #eef3fb;">{{ $booking->pnr }}</td></tr>
        @endif
    </table>

    <table role="presentation" width="100%" cellpadding="9" cellspacing="0" style="margin-top:12px;background:#f2f7fe;border-radius:12px;font-size:14px;">
        <tr><td style="color:#5b6b86;">Invoice total</td><td align="right">{{ money($booking->sale_price) }}</td></tr>
        <tr><td style="color:#5b6b86;">Received so far</td><td align="right">{{ money($booking->received_total) }}</td></tr>
        <tr><td style="font-weight:bold;">Amount remaining</td><td align="right" style="font-weight:bold;color:{{ $paid ? '#0e6b32' : '#8a5300' }};">{{ money($booking->remaining) }}</td></tr>
    </table>

    @if (! $paid && $booking->due_date)
        <p>The remaining balance is due by <strong>{{ fmt_date($booking->due_date) }}</strong>.</p>
    @endif
    <p>Your receipt is attached as a PDF for your records.</p>
    <p>Kind regards,<br>{{ setting('company_name', 'Your Flight Hub Ltd') }}</p>
@endsection