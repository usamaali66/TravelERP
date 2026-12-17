@extends('pdf.layout')
@section('title', 'Invoice '.$booking->invoice_no)
@section('kind', 'Invoice')
@section('ref')
    No. <b>{{ $booking->invoice_no }}</b> &nbsp;&middot;&nbsp; {{ fmt_date($booking->created_at) }}
@endsection

@php
    $remaining = (string) $booking->remaining;
    $paid = ! \App\Support\Money::isPositive($remaining);
    $flights = collect($items)->contains(fn ($item) => $item['type'] === 'flight');
@endphp

@section('styles')
    .route { margin-top: 18px; background: #1d479f; color: #fff; border-radius: 12px; }
    .route > tbody > tr > td { padding: 16px 20px; vertical-align: middle; }
    .route .place { font-size: 16px; font-weight: bold; line-height: 1.25; }
    .route .label { color: #b9d3ff; }
    .route .mid { width: 24%; text-align: center; }
    .route .line { border-top: 2px dashed #7fb0ff; height: 0; margin: 6px 0; }
    .route .to { text-align: right; }
    .money { margin-top: 14px; border-radius: 10px; border: 1px solid #dbe7f7; }
    .money td { padding: 11px 16px; width: 33.33%; }
    .money .value { font-size: 17px; font-weight: bold; }
    .money .last { background: {{ $paid ? '#e6f6ec' : '#fff4dd' }}; color: {{ $paid ? '#0e6b32' : '#8a5300' }}; }
    .money .last .label { color: inherit; }
    .flight { margin-bottom: 8px; border: 1px solid #dbe7f7; border-left: 4px solid #2f6fed; page-break-inside: avoid; }
    .flight td { padding: 9px 12px; }
    .flight .head td { background: #f2f7fe; padding: 7px 12px; vertical-align: middle; font-weight: bold; }
    .flight .airline { height: 20px; max-width: 96px; vertical-align: middle; }
    .flight .time { font-size: 13.5px; font-weight: bold; color: #1d479f; }
    .leg { margin: 12px 0 7px; font-weight: bold; color: #0f1f3d; }
    .transit { margin: 0 0 8px; padding: 5px 12px; text-align: center; font-size: 10.5px; color: #5b6b86; background: #f8fbff; border: 1px dashed #bcd2f3; border-radius: 8px; page-break-inside: avoid; }
    .line-text { margin: 0 0 5px; }
    .terms { margin-top: 28px; }
    .terms h2 { margin: 0 0 4px; font-size: 18px; color: #1d479f; }
    .terms h3 { margin: 11px 0 2px; font-size: 11.5px; color: #0f1f3d; }
    .terms p { margin: 0 0 3px; font-size: 10.2px; line-height: 1.5; color: #33435f; }
    @if ($screen ?? false)
        .route .place { font-size: 19px; } .terms h2 { font-size: 22px; } .terms h3 { font-size: 14px; } .terms p { font-size: 12.5px; }
        @media (max-width: 640px) { .route .mid { display: none; } .route .to { text-align: left; } }
        @media print { .terms p { font-size: 10.2px; } .terms h3 { font-size: 11.5px; } }
    @endif
@endsection

@if ($screen ?? false)
    @section('toolbar')
        <div class="bar">
            <a href="{{ route('sales.bookings.show', $booking->id) }}">&larr; Back to booking</a>
            <div>
                <button type="button" onclick="window.print()">Print</button>
                <button type="button" id="copy-for-email">Copy for e-mail</button>
                <a class="main" href="{{ route('sales.bookings.invoice-pdf', $booking->id) }}">Download PDF</a>
            </div>
        </div>
        <p id="copy-hint" role="status" style="max-width:880px;margin:-6px auto 14px;font-weight:700;color:#1d479f;"></p>
        {{-- Kept out of sight until it is copied. --}}
        <template id="email-copy">@include('pdf.invoice-email')</template>
        <script>
            (function () {
                var button = document.getElementById('copy-for-email');
                var hint = document.getElementById('copy-hint');

                // Older browsers: select a hidden copy of the invoice and use the ordinary copy command.
                function copyBySelecting(html) {
                    var holder = document.createElement('div');
                    holder.contentEditable = 'true';
                    holder.style.cssText = 'position:fixed;left:-9999px;top:0;';
                    holder.innerHTML = html;
                    document.body.appendChild(holder);
                    var range = document.createRange();
                    range.selectNodeContents(holder);
                    var selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(range);
                    var copied = document.execCommand('copy');
                    selection.removeAllRanges();
                    holder.remove();
                    return copied;
                }

                function report(copied) {
                    hint.textContent = copied
                        ? 'Copied. Open your e-mail and press Ctrl + V.'
                        : 'The browser did not allow copying. Use Download PDF and attach it instead.';
                }

                button.addEventListener('click', function () {
                    var template = document.getElementById('email-copy');
                    var html = template.innerHTML.trim();
                    var text = template.content.textContent.replace(/[ \t]+/g, ' ').replace(/\s*\n\s*/g, '\n').trim();

                    if (!navigator.clipboard || !window.ClipboardItem) {
                        report(copyBySelecting(html));
                        return;
                    }
                    navigator.clipboard.write([new ClipboardItem({
                        'text/html': new Blob([html], { type: 'text/html' }),
                        'text/plain': new Blob([text], { type: 'text/plain' }),
                    })]).then(function () { report(true); }, function () { report(copyBySelecting(html)); });
                });
            })();
        </script>
    @endsection
@endif

@section('content')
    <table class="route stack"><tr>
        <td>
            <span class="label">Departing from</span>
            <div class="place">{{ $booking->departure_airport }}</div>
            <div>{{ fmt_date($booking->departure_date) }}</div>
        </td>
        <td class="mid">
            <span class="label">{{ lookup_label('flight_types', $booking->flight_type) }}</span>
            <div class="line"></div>
            <span class="label">{{ $booking->stopover_detail ? 'via '.$booking->stopover_detail : $booking->stopover_type->label() }}</span>
        </td>
        <td class="to">
            <span class="label">{{ $booking->return_date ? 'Returning from' : 'Going to' }}</span>
            <div class="place">{{ $booking->destination }}</div>
            <div>{{ $booking->return_date ? fmt_date($booking->return_date) : '' }}</div>
        </td>
    </tr></table>

    <table class="stack" style="margin-top: 14px"><tr>
        <td class="box" style="width: 42%">
            <span class="label">Invoice to</span>
            <div style="font-size: 15px; font-weight: bold; margin-bottom: 5px">{{ trim(lookup_label('titles', $booking->title).' '.$booking->customer_name, ' —') }}</div>
            <div>{{ $booking->phone }}</div>
            <div>{{ $booking->email }}</div>
            @if ($booking->post_code)<div>{{ $booking->post_code }}</div>@endif
        </td>
        <td class="gap"></td>
        <td class="box">
            <table class="facts">
                <tr>
                    <td><span class="label">Booking confirmation</span><b>{{ $booking->pnr }}</b></td>
                    <td><span class="label">Airline</span>{{ $booking->airline?->name ?? '—' }}</td>
                    <td><span class="label">Class</span>{{ lookup_label('booking_classes', $booking->booking_class) }}</td>
                </tr>
                <tr>
                    <td>@if ($booking->baggage)<span class="label">Baggage</span>{{ $booking->baggage }}@endif</td>
                    <td><span class="label">Your agent</span>{{ $booking->creator?->name ?? '—' }}</td>
                    <td><span class="label">Payment due</span>{{ $paid ? 'Paid' : fmt_date($booking->due_date) }}</td>
                </tr>
            </table>
        </td>
    </tr></table>

    <div class="section">Passengers</div>
    <div class="wide">
        <table class="grid">
            <thead><tr><th>Title</th><th>First name</th><th>Middle name</th><th>Surname</th><th>Age</th><th class="num">Amount</th></tr></thead>
            <tbody>
                @foreach ($booking->passengers as $passenger)
                    <tr @class(['alt' => $loop->even])>
                        <td>{{ lookup_label('titles', $passenger->title) }}</td>
                        <td>{{ $passenger->first_name }}</td>
                        <td>{{ $passenger->middle_name ?: '—' }}</td>
                        <td>{{ $passenger->surname }}</td>
                        <td>{{ $ageGroups[$passenger->id] }}</td>
                        <td class="num">{{ money($passenger->total()) }}</td>
                    </tr>
                @endforeach
                <tr class="sum"><td colspan="5">Grand total</td><td class="num">{{ money($booking->sale_price) }}</td></tr>
            </tbody>
        </table>
    </div>

    <table class="money stack keep"><tr>
        <td><span class="label">Total</span><div class="value">{{ money($booking->sale_price) }}</div></td>
        <td><span class="label">Received</span><div class="value">{{ money($booking->received_total) }}</div></td>
        <td class="last"><span class="label">{{ $paid ? 'Remaining' : 'Remaining to pay' }}</span><div class="value">{{ money($remaining) }}</div></td>
    </tr></table>

    @if ($items !== [])
        <div class="section">Flight itinerary</div>
        @foreach ($items as $item)
            @switch($item['type'])
                @case('flight')
                    <table class="flight">
                        <tr class="head">
                            <td>@if ($item['logo'] !== '')<img class="airline" src="{{ $item['logo'] }}" alt="">&nbsp;&nbsp; @endif{{ $item['text'] ?: 'Flight' }}</td>
                            <td class="num muted">{{ $item['duration'] }}</td>
                        </tr>
                        <tr>
                            <td style="width: 50%"><span class="label">Departs</span><div class="time">{{ $item['depart_time'] }}</div>{{ $item['depart'] }}</td>
                            <td style="width: 50%"><span class="label">Arrives</span><div class="time">{{ $item['arrive_time'] }}</div>{{ $item['arrive'] }}</td>
                        </tr>
                    </table>
                    @break
                @case('leg')
                    <div class="leg">{{ $item['text'] }}</div>
                    @break
                @case('transit')
                    <div class="transit">{{ $item['text'] }}</div>
                    @break
                @case('image')
                    <p><img src="{{ $item['logo'] }}" alt="Flight details" style="max-width: 100%"></p>
                    @break
                @default
                    <p class="line-text">{{ $item['text'] }}</p>
            @endswitch
        @endforeach
    @endif

    @if ($terms !== [])
        <div class="terms">
            <h2>Booking Terms &amp; Conditions</h2>
            @foreach ($terms as $section)
                <div class="keep">
                    @if ($section['heading'] !== '')<h3>{{ $section['heading'] }}</h3>@endif
                    @foreach ($section['paragraphs'] as $paragraph)<p>{{ $paragraph }}</p>@endforeach
                </div>
            @endforeach
        </div>
    @endif
@endsection
