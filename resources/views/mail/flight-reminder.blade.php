@extends('mail.layout')

@section('body')
    <p>Dear {{ $booking->customer_name }},</p>
    <p>This is a friendly reminder that your flight is in <strong>{{ $daysBefore }} {{ \Illuminate\Support\Str::plural('day', $daysBefore) }}</strong>.</p>
    <table role="presentation" width="100%" cellpadding="8" cellspacing="0" style="background:#f2f7fe;border-radius:14px;font-size:14px;">
        <tr><td style="color:#5b6b86;">Booking</td><td align="right"><strong>{{ $booking->invoice_no }}</strong></td></tr>
        <tr><td style="color:#5b6b86;">Route</td><td align="right">{{ $booking->route() }}</td></tr>
        <tr><td style="color:#5b6b86;">Departure</td><td align="right">{{ fmt_date($booking->departure_date) }}</td></tr>
        <tr><td style="color:#5b6b86;">PNR</td><td align="right">{{ $booking->pnr }}</td></tr>
    </table>
    @if ($booking->airline_segments)
        <p style="white-space:pre-line;font-family:Consolas,monospace;font-size:13px;background:#f2f7fe;border-radius:14px;padding:12px;">{{ $booking->airline_segments }}</p>
    @endif
    @if ((float) $booking->remaining > 0)
        <p>Please note that <strong>{{ money($booking->remaining) }}</strong> is still due on this booking.</p>
    @endif
    <p>Have a pleasant journey,<br>{{ setting('company_name', 'Your Flight Hub Ltd') }}</p>
@endsection
