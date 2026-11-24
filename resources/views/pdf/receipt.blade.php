<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt {{ $booking->invoice_no }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0f1f3d; font-size: 12px; margin: 0; }
        .head { background: #2f6fed; color: #fff; padding: 18px 24px; }
        .head h1 { margin: 0; font-size: 20px; }
        .body { padding: 24px; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        td { padding: 8px 10px; border-bottom: 1px solid #dbe7f7; }
        td.label { color: #5b6b86; width: 40%; }
        .total td { font-weight: bold; background: #f2f7fe; }
        .foot { margin-top: 28px; color: #5b6b86; font-size: 11px; }
    </style>
</head>
<body>
    <div class="head"><h1>{{ setting('company_name', 'Your Flight Hub Ltd') }} · Payment receipt</h1></div>
    <div class="body">
        <p>Received from <strong>{{ $booking->customer_name }}</strong> for booking <strong>{{ $booking->invoice_no }}</strong> ({{ $booking->route() }}, departing {{ fmt_date($booking->departure_date) }}).</p>
        <table>
            <tr><td class="label">Amount received</td><td>{{ money($payment->amount, $payment->currency) }}@if ($payment->currency !== 'GBP') ({{ money($payment->amount_gbp) }})@endif</td></tr>
            <tr><td class="label">Method</td><td>{{ lookup_label('payment_methods', $payment->method) }}</td></tr>
            <tr><td class="label">Source</td><td>{{ lookup_label('payment_sources', $payment->source) }}</td></tr>
            <tr><td class="label">Date</td><td>{{ fmt_date($payment->paid_at) }}</td></tr>
            <tr><td class="label">Reference</td><td>{{ $payment->reference ?: '—' }}</td></tr>
            <tr><td class="label">Sale price</td><td>{{ money($booking->sale_price) }}</td></tr>
            <tr class="total"><td class="label">Amount remaining</td><td>{{ money($booking->remaining) }}</td></tr>
        </table>
        <p class="foot">{{ setting('company_name', 'Your Flight Hub Ltd') }}@if (setting('company_email')) · {{ setting('company_email') }}@endif · Issued {{ fmt_datetime(now()) }}</p>
    </div>
</body>
</html>
