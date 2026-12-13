@extends('pdf.layout')
@section('title', 'Salary slip '.$salary->periodLabel())
@section('kind', 'Salary slip')
@section('ref')
    <b>{{ $salary->periodLabel() }}</b>
@endsection

@php
    $in = $salary->lines->where('kind', 'in')->values();
    $out = $salary->lines->where('kind', 'out')->values();
    $count = fn ($line) => empty($line->meta['days']) ? '' : ' ('.$line->meta['days'].' '.str('day')->plural((int) ceil((float) $line->meta['days'])).')';
@endphp

@section('styles')
    .pay th { width: 25%; }
    .pay .split { border-left: 1px solid #dbe7f7; }
    .net { margin-top: 16px; }
    .net td { vertical-align: middle; }
    .net .big { font-size: 27px; }
    .sign { margin-top: 70px; }
    .sign td { width: 42%; border-top: 1px solid #9fb4d6; padding-top: 5px; color: #5b6b86; font-size: 10.5px; }
    .sign .gap { border: 0; width: 16%; }
@endsection

@section('content')
    <table class="box" style="margin-top: 18px"><tr><td>
        <span class="label">Employee</span>
        <div style="font-size: 18px; font-weight: bold; margin-bottom: 8px">{{ $salary->employeeName() }}</div>
        <table class="facts">
            <tr>
                <td><span class="label">Designation</span>{{ $salary->user?->designation?->name ?? '—' }}</td>
                <td><span class="label">Department</span>{{ $salary->user?->department?->name ?? '—' }}</td>
                <td><span class="label">Joining date</span>{{ fmt_date($salary->user?->joining_date) }}</td>
            </tr>
            <tr>
                <td><span class="label">Pay period</span>{{ $salary->periodLabel() }}</td>
                <td><span class="label">Working days</span>{{ $salary->working_days }}</td>
                <td><span class="label">Daily rate</span>{{ money($salary->daily_rate, 'PKR', 2) }}</td>
            </tr>
        </table>
    </td></tr></table>

    <div class="section">Salary details</div>
    <table class="grid pay">
        <thead><tr><th>Earnings</th><th class="num">Amount</th><th>Deductions</th><th class="num">Amount</th></tr></thead>
        <tbody>
            @for ($row = 0; $row < max($in->count(), $out->count(), 1); $row++)
                <tr @class(['alt' => $row % 2 === 1])>
                    <td>{{ isset($in[$row]) ? $in[$row]->label.$count($in[$row]) : '' }}</td>
                    <td class="num">{{ isset($in[$row]) ? money($in[$row]->amount, 'PKR', 0) : '' }}</td>
                    <td class="split">{{ isset($out[$row]) ? $out[$row]->label.$count($out[$row]) : ($row === 0 ? 'No deductions' : '') }}</td>
                    <td class="num">{{ isset($out[$row]) ? money($out[$row]->amount, 'PKR', 0) : '' }}</td>
                </tr>
            @endfor
            <tr class="sum">
                <td>Total earnings</td><td class="num">{{ money($salary->total_in, 'PKR', 0) }}</td>
                <td class="split">Total deductions</td><td class="num">{{ money($salary->total_out, 'PKR', 0) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="hero net keep"><tr>
        <td>
            <span class="label">Net salary</span>
            <div class="big">{{ money($salary->net_pkr, 'PKR', 0) }}</div>
        </td>
        <td class="num">
            @if ($salary->net_gbp !== null)<span class="label">Equals</span><b>{{ money($salary->net_gbp) }}</b>@endif
        </td>
    </tr></table>

    <p class="muted small" style="margin-top: 12px">Profit on files issued in {{ $salary->periodLabel() }}: {{ money($salary->total_profit_gbp) }} (shown for information, not paid). Slip generated {{ fmt_datetime($salary->created_at) }}.</p>

    <table class="sign keep"><tr><td>Employee signature</td><td class="gap"></td><td>For {{ \App\Support\Branding::name() }}</td></tr></table>
@endsection
