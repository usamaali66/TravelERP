<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Salary slip</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0f1f3d; font-size: 12px; margin: 0; }
        .head { background: #2f6fed; color: #fff; padding: 18px 24px; }
        .head h1 { margin: 0; font-size: 18px; }
        .body { padding: 24px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        td { padding: 7px 10px; border-bottom: 1px solid #dbe7f7; }
        td.amount { text-align: right; }
        .total td { font-weight: bold; background: #f2f7fe; }
        .net { background: #e1ecff; padding: 14px; border-radius: 10px; font-size: 16px; font-weight: bold; }
        h3 { margin: 14px 0 6px; }
        .meta { color: #5b6b86; }
    </style>
</head>
<body>
    <div class="head"><h1>{{ setting('company_name', 'Your Flight Hub Ltd') }} · Salary slip · {{ $salary->periodLabel() }}</h1></div>
    <div class="body">
        <p class="meta">{{ $salary->user?->name }} · {{ $salary->user?->designation?->name }} · Basic {{ money($salary->basic_salary, 'PKR', 0) }} · {{ $salary->working_days }} working days</p>
        <h3>Money in</h3>
        <table>
            @foreach ($salary->lines->where('kind', 'in') as $line)
                <tr><td>{{ $line->label }}</td><td class="amount">{{ money($line->amount, 'PKR', 0) }}</td></tr>
            @endforeach
            <tr class="total"><td>Total in</td><td class="amount">{{ money($salary->total_in, 'PKR', 0) }}</td></tr>
        </table>
        <h3>Money out</h3>
        <table>
            @foreach ($salary->lines->where('kind', 'out') as $line)
                <tr><td>{{ $line->label }}</td><td class="amount">{{ money($line->amount, 'PKR', 0) }}</td></tr>
            @endforeach
            <tr class="total"><td>Total out</td><td class="amount">{{ money($salary->total_out, 'PKR', 0) }}</td></tr>
        </table>
        <p class="net">Net salary {{ money($salary->net_pkr, 'PKR', 0) }}@if ($salary->net_gbp !== null) (≈ {{ money($salary->net_gbp) }})@endif</p>
        <p class="meta">Total profit this month (shown, not paid): {{ money($salary->total_profit_gbp) }}. Generated {{ fmt_datetime($salary->created_at) }}.</p>
    </div>
</body>
</html>
