@extends('mail.layout')

@section('body')
    <p>Hello {{ $booking->creator?->name }},</p>
    <p>Your customer <strong>{{ $booking->customer_name }}</strong> flies in <strong>{{ $daysBefore }} {{ \Illuminate\Support\Str::plural('day', $daysBefore) }}</strong>. Please check the file and call them if anything is open.</p>
    <table role="presentation" width="100%" cellpadding="8" cellspacing="0" style="background:#f2f7fe;border-radius:14px;font-size:14px;">
        <tr><td style="color:#5b6b86;">Booking</td><td align="right"><strong>{{ $booking->invoice_no }}</strong></td></tr>
        <tr><td style="color:#5b6b86;">Phone</td><td align="right">{{ $booking->phone }}</td></tr>
        <tr><td style="color:#5b6b86;">Route</td><td align="right">{{ $booking->route() }}</td></tr>
        <tr><td style="color:#5b6b86;">Departure</td><td align="right">{{ fmt_date($booking->departure_date) }}</td></tr>
        <tr><td style="color:#5b6b86;">PNR</td><td align="right">{{ $booking->pnr }}</td></tr>
        <tr><td style="color:#5b6b86;">Stage</td><td align="right">{{ $booking->stage->label() }}</td></tr>
        <tr><td style="color:#5b6b86;">Remaining to collect</td><td align="right"><strong>{{ money($booking->remaining) }}</strong></td></tr>
    </table>
    <p style="margin-top:20px;"><a href="{{ route('sales.bookings.show', $booking->id) }}" style="display:inline-block;background:#2f6fed;color:#ffffff;text-decoration:none;font-weight:bold;padding:11px 22px;border-radius:999px;">Open the booking</a></p>
@endsection
