@extends('pdf.layout')
@section('title', 'Receipt '.$booking->invoice_no)
@section('kind', 'Receipt')
@section('ref')
    No. <b>{{ $booking->invoice_no }}-{{ $payment->id }}</b> &nbsp;&middot;&nbsp; {{ fmt_date($payment->paid_at) }}
@endsection

@php($paid = ! \App\Support\Money::isPositive($booking->remaining))

@section('styles')
    .hero td { vertical-align: middle; }
    .hero .big { font-size: 27px; }
    .stamp { display: inline-block; border: 2px solid #b9d3ff; border-radius: 8px; padding: 6px 14px; font-size: 14px; font-weight: bold; letter-spacing: 1.5px; color: #fff; }
    .money { margin-top: 14px; border: 1px solid #dbe7f7; }
    .money td { padding: 11px 16px; width: 33.33%; }
    .money .value { font-size: 17px; font-weight: bold; }
    .money .last { background: {{ $paid ? '#e6f6ec' : '#fff4dd' }}; color: {{ $paid ? '#0e6b32' : '#8a5300' }}; }
    .money .last .label { color: inherit; }
@endsection

@section('content')
    <table class="hero" style="margin-top: 18px"><tr>
        <td>
            <span class="label">Payment received</span>
            <div class="big">{{ money($payment->amount, $payment->currency) }}</div>
            @if ($payment->currency !== 'GBP')<div>equals {{ money($payment->amount_gbp) }}</div>@endif
        </td>
        <td class="num"><span class="stamp">{{ $paid ? 'PAID IN FULL' : 'RECEIVED' }}</span></td>
    </tr></table>

    <table class="stack" style="margin-top: 14px"><tr>
        <td class="box" style="width: 42%">
            <span class="label">Received from</span>
            <div style="font-size: 15px; font-weight: bold; margin-bottom: 5px">{{ trim(lookup_label('titles', $booking->title).' '.$booking->customer_name, ' —') }}</div>
            <div>{{ $booking->phone }}</div>
            <div>{{ $booking->email }}</div>
        </td>
        <td class="gap"></td>
        <td class="box">
            <table class="facts">
                <tr>
                    <td><span class="label">Method</span>{{ lookup_label('payment_methods', $payment->method) }}</td>
                    <td><span class="label">Paid to</span>{{ lookup_label('payment_sources', $payment->source) }}</td>
                </tr>
                <tr>
                    <td><span class="label">Payment date</span>{{ fmt_date($payment->paid_at) }}</td>
                    <td><span class="label">Reference</span>{{ $payment->reference ?: '—' }}</td>
                </tr>
            </table>
        </td>
    </tr></table>

    <div class="section">For this booking</div>
    <table class="grid">
        <thead><tr><th>Invoice</th><th>Booking confirmation</th><th>Route</th><th>Departure</th><th>Return</th></tr></thead>
        <tbody><tr>
            <td><b>{{ $booking->invoice_no }}</b></td>
            <td>{{ $booking->pnr }}</td>
            <td>{{ $booking->departure_airport }} to {{ $booking->destination }}</td>
            <td>{{ fmt_date($booking->departure_date) }}</td>
            <td>{{ $booking->return_date ? fmt_date($booking->return_date) : '—' }}</td>
        </tr></tbody>
    </table>

    @if ($booking->passengers->isNotEmpty())
        <div class="section">Passengers</div>
        <div class="box">{{ $booking->passengers->map(fn ($passenger) => $passenger->fullName())->implode(', ') }}</div>
    @endif

    <div class="section">Payments on this booking</div>
    <table class="grid">
        <thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="num">Amount</th></tr></thead>
        <tbody>
            @foreach ($booking->payments()->orderBy('paid_at')->orderBy('id')->get() as $paidRow)
                <tr @class(['alt' => $loop->even])>
                    <td>{{ fmt_date($paidRow->paid_at) }}@if ($paidRow->is($payment)) <span class="pill">This receipt</span>@endif</td>
                    <td>{{ lookup_label('payment_methods', $paidRow->method) }}</td>
                    <td>{{ $paidRow->reference ?: '—' }}</td>
                    <td class="num">{{ money($paidRow->amount, $paidRow->currency) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="money stack keep"><tr>
        <td><span class="label">Invoice total</span><div class="value">{{ money($booking->sale_price) }}</div></td>
        <td><span class="label">Received so far</span><div class="value">{{ money($booking->received_total) }}</div></td>
        <td class="last"><span class="label">{{ $paid ? 'Remaining' : 'Remaining to pay' }}</span><div class="value">{{ money($booking->remaining) }}</div>@if (! $paid)<div class="small">due by {{ fmt_date($booking->due_date) }}</div>@endif</td>
    </tr></table>

    <p style="margin-top: 20px">Thank you for your payment. Please keep this receipt for your records.</p>
@endsection
