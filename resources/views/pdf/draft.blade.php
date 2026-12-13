@extends('pdf.layout')
@section('title', $draft->type->name.' '.$draft->draft_no)
@section('kind', str($draft->type->name)->replaceEnd(' draft', ''))
@section('ref')
    No. <b>{{ $draft->draft_no }}</b> &nbsp;&middot;&nbsp; {{ fmt_date($draft->updated_at) }}
@endsection

@php
    $booking = $draft->booking;
    $letters = array_filter(\App\Services\Booking\DraftLetter::fields($draft->type), fn (array $field): bool => filled($draft->value($field['key'])));
    $rows = array_filter($draft->type->fields(), fn (array $field): bool => $field['type'] !== 'file' && empty($field['template']) && filled($draft->value($field['key'])));
@endphp

@section('styles')
    .letter { margin-top: 8px; border-left: 4px solid #2f6fed; background: #f8fbff; padding: 16px 20px; font-size: 13px; line-height: 1.75; white-space: pre-line; }
    .values td { padding: 8px 10px; border-bottom: 1px solid #dbe7f7; }
    .values .name { width: 34%; color: #5b6b86; }
    .sign { margin-top: 46px; }
    .sign td { width: 46%; border-top: 1px solid #9fb4d6; padding-top: 5px; color: #5b6b86; font-size: 10.5px; }
    .sign .gap { border: 0; width: 8%; }
@endsection

@section('content')
    <table class="hero" style="margin-top: 18px"><tr>
        <td><span class="label">Customer</span><b>{{ $booking->customer_name }}</b></td>
        <td><span class="label">Invoice</span><b>{{ $booking->invoice_no }}</b></td>
        <td><span class="label">Booking confirmation</span><b>{{ $booking->pnr }}</b></td>
        <td><span class="label">Route</span><b>{{ $booking->departure_airport }} to {{ $booking->destination }}</b></td>
    </tr></table>

    @if ($rows !== [])
        <div class="section">Details</div>
        <table class="values">
            @foreach ($rows as $field)
                @php($value = $draft->value($field['key']))
                <tr>
                    <td class="name">{{ $field['label'] }}</td>
                    <td>{!! nl2br(e(match ($field['type']) {
                        'date' => fmt_date($value),
                        'number' => money($value),
                        default => (string) $value,
                    })) !!}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @foreach ($letters as $field)
        <div class="keep">
            <div class="section">{{ $field['label'] }}</div>
            <div class="letter">{{ \App\Services\Booking\DraftLetter::text($draft, $field['key']) }}</div>
            <table class="sign"><tr><td>Signature of {{ $booking->customer_name }}</td><td class="gap"></td><td>Date</td></tr></table>
        </div>
    @endforeach

    <p class="muted small" style="margin-top: 24px">Prepared by {{ $draft->creator?->name ?? \App\Support\Branding::name() }}</p>
@endsection
