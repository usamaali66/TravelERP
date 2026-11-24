<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Statement {{ $supplier->name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0f1f3d; font-size: 10px; margin: 0; }
        .head { background: #2f6fed; color: #fff; padding: 16px 22px; }
        .head h1 { margin: 0; font-size: 16px; }
        .body { padding: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; background: #f2f7fe; color: #5b6b86; padding: 6px; }
        td { padding: 6px; border-bottom: 1px solid #dbe7f7; }
        .num { text-align: right; }
        .total td { font-weight: bold; background: #f2f7fe; }
    </style>
</head>
<body>
    <div class="head"><h1>{{ setting('company_name', 'Your Flight Hub Ltd') }} · Supplier statement · {{ $supplier->name }}</h1></div>
    <div class="body">
        <p>{{ fmt_date($from) }} – {{ fmt_date($to) }} · amounts in GBP</p>
        <table>
            <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Description</th><th class="num">Owed</th><th class="num">Paid</th><th class="num">Balance</th></tr></thead>
            <tbody>
                <tr class="total"><td colspan="6">Opening balance</td><td class="num">{{ money($statement['opening']) }}</td></tr>
                @foreach ($statement['lines'] as $line)
                    <tr>
                        <td>{{ fmt_date($line['date']) }}</td><td>{{ $line['type'] }}</td><td>{{ $line['reference'] }}</td><td>{{ $line['description'] }}</td>
                        <td class="num">{{ (float) $line['debit'] ? money($line['debit']) : '' }}</td><td class="num">{{ (float) $line['credit'] ? money($line['credit']) : '' }}</td><td class="num">{{ money($line['balance']) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="6">Closing balance</td><td class="num">{{ money($statement['closing']) }}</td></tr>
            </tbody>
        </table>
    </div>
</body>
</html>
