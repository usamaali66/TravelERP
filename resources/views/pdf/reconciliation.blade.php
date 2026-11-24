<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reconciliation report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0f1f3d; font-size: 10px; margin: 0; }
        .head { background: #2f6fed; color: #fff; padding: 16px 22px; }
        .head h1 { margin: 0; font-size: 16px; }
        .body { padding: 20px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th { text-align: left; background: #f2f7fe; color: #5b6b86; padding: 6px; }
        td { padding: 6px; border-bottom: 1px solid #dbe7f7; }
        .num { text-align: right; }
        h3 { margin: 12px 0 6px; }
    </style>
</head>
<body>
    <div class="head"><h1>{{ setting('company_name', 'Your Flight Hub Ltd') }} · Reconciliation report · {{ fmt_date($from) }} – {{ fmt_date($to) }}</h1></div>
    <div class="body">
        <h3>Per payment method (GBP)</h3>
        <table><tr><th>Method</th><th class="num">Total</th><th class="num">Matched</th></tr>
            @foreach ($methods as $row)<tr><td>{{ $row['label'] }}</td><td class="num">{{ money($row['total']) }}</td><td class="num">{{ money($row['matched']) }}</td></tr>@endforeach
        </table>
        <h3>Per payment source (GBP)</h3>
        <table><tr><th>Source</th><th class="num">Total</th></tr>
            @foreach ($sources as $row)<tr><td>{{ $row['label'] }}</td><td class="num">{{ money($row['total']) }}</td></tr>@endforeach
        </table>
        <h3>Unmatched receipts</h3>
        <table><tr><th>Date</th><th>Booking</th><th class="num">GBP</th></tr>
            @forelse ($receipts as $payment)<tr><td>{{ fmt_date($payment->paid_at) }}</td><td>{{ $payment->booking?->invoice_no }}</td><td class="num">{{ money($payment->amount_gbp) }}</td></tr>@empty<tr><td colspan="3">None</td></tr>@endforelse
        </table>
        <h3>Unmatched and disputed statement lines</h3>
        <table><tr><th>Date</th><th>Description</th><th class="num">Amount</th><th>Status</th></tr>
            @forelse ($lines as $line)<tr><td>{{ fmt_date($line->line_date) }}</td><td>{{ $line->description }}</td><td class="num">{{ $line->amount }}</td><td>{{ $line->status->label() }}</td></tr>@empty<tr><td colspan="4">None</td></tr>@endforelse
        </table>
    </div>
</body>
</html>
