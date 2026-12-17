{{--
    The invoice as it is pasted into Outlook or webmail ("Copy for e-mail"). E-mail programs ignore style sheets and
    most layout rules, so this repeats the printed invoice with fixed-width tables and styles on every element.
--}}
@php
    $navy = '#1d479f';
    $pale = '#f2f7fe';
    $edge = '#dbe7f7';
    $muted = '#5b6b86';
    $remaining = (string) $booking->remaining;
    $paid = ! \App\Support\Money::isPositive($remaining);
    $label = "font-size:10px;letter-spacing:.7px;text-transform:uppercase;color:{$muted};";
    $section = "font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:bold;color:{$navy};letter-spacing:.6px;text-transform:uppercase;margin:0;padding:0;";
    $head = "background-color:{$navy};color:#ffffff;font-size:10px;letter-spacing:.5px;text-transform:uppercase;font-weight:bold;padding:8px 10px;";
    $cell = "padding:8px 10px;border-top:1px solid {$edge};font-size:12px;";
    $table = 'role="presentation" border="0" cellspacing="0" cellpadding="0"';
    // Outlook drops margins around tables, so gaps are real empty lines.
    $gap = fn (int $px): string => "<p style=\"margin:0;font-size:4px;line-height:{$px}px;\">&nbsp;</p>";
@endphp
<table {!! $table !!} width="680" style="width:680px;border-collapse:collapse;background-color:#ffffff;color:#0f1f3d;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.45;">
    <tr>
        <td style="padding:0;">
            <table {!! $table !!} width="100%" style="width:100%;border-collapse:collapse;"><tr>
                <td width="34%" height="9" bgcolor="{{ $navy }}" style="background-color:{{ $navy }};font-size:0;line-height:0;">&nbsp;</td>
                <td width="46%" height="9" bgcolor="#2f6fed" style="background-color:#2f6fed;font-size:0;line-height:0;">&nbsp;</td>
                <td width="20%" height="9" bgcolor="#5ab4ff" style="background-color:#5ab4ff;font-size:0;line-height:0;">&nbsp;</td>
            </tr></table>
        </td>
    </tr>
    <tr>
        <td style="padding:18px 26px 26px;">
            <table {!! $table !!} width="100%" style="width:100%;border-collapse:collapse;"><tr>
                <td valign="middle"><img src="{{ \App\Support\Branding::emailLogoUrl() }}" width="105" height="112" alt="{{ \App\Support\Branding::name() }}" style="display:block;border:0;width:105px;height:112px;"></td>
                <td valign="middle" align="right" style="text-align:right;">
                    <span style="font-size:25px;font-weight:bold;letter-spacing:1.5px;color:{{ $navy }};">INVOICE</span><br>
                    <span style="color:{{ $muted }};">No. <b style="color:#0f1f3d;">{{ $booking->invoice_no }}</b> &middot; {{ fmt_date($booking->created_at) }}</span>
                </td>
            </tr></table>

            {!! $gap(16) !!}
            <table {!! $table !!} width="100%" bgcolor="{{ $navy }}" style="width:100%;border-collapse:collapse;background-color:{{ $navy }};color:#ffffff;"><tr>
                <td width="38%" valign="middle" style="padding:16px 20px;color:#ffffff;">
                    <span style="{{ $label }}color:#b9d3ff;">Departing from</span><br>
                    <b style="font-size:16px;">{{ $booking->departure_airport }}</b><br>
                    {{ fmt_date($booking->departure_date) }}
                </td>
                <td width="24%" valign="middle" align="center" style="padding:16px 4px;text-align:center;color:#ffffff;">
                    <span style="{{ $label }}color:#b9d3ff;">{{ lookup_label('flight_types', $booking->flight_type) }}</span><br>
                    <span style="color:#7fb0ff;">- - - - - - - - &#9992;</span><br>
                    <span style="{{ $label }}color:#b9d3ff;">{{ $booking->stopover_detail ? 'via '.$booking->stopover_detail : $booking->stopover_type->label() }}</span>
                </td>
                <td width="38%" valign="middle" align="right" style="padding:16px 20px;text-align:right;color:#ffffff;">
                    <span style="{{ $label }}color:#b9d3ff;">{{ $booking->return_date ? 'Returning from' : 'Going to' }}</span><br>
                    <b style="font-size:16px;">{{ $booking->destination }}</b><br>
                    {{ $booking->return_date ? fmt_date($booking->return_date) : '' }}
                </td>
            </tr></table>

            {!! $gap(14) !!}
            <table {!! $table !!} width="100%" style="width:100%;border-collapse:collapse;"><tr>
                <td width="40%" valign="top" bgcolor="{{ $pale }}" style="background-color:{{ $pale }};padding:13px 16px;">
                    <span style="{{ $label }}">Invoice to</span><br>
                    <b style="font-size:15px;">{{ trim(lookup_label('titles', $booking->title).' '.$booking->customer_name, ' —') }}</b><br>
                    {{ $booking->phone }}<br>
                    {{ $booking->email }}
                    @if ($booking->post_code)<br>{{ $booking->post_code }}@endif
                </td>
                <td width="14" style="width:14px;font-size:0;">&nbsp;</td>
                <td valign="top" bgcolor="{{ $pale }}" style="background-color:{{ $pale }};padding:9px 16px;">
                    <table {!! $table !!} width="100%" style="width:100%;border-collapse:collapse;">
                        <tr>
                            <td width="38%" valign="top" style="padding:5px 8px 5px 0;"><span style="{{ $label }}">Booking confirmation</span><br><b>{{ $booking->pnr }}</b></td>
                            <td width="36%" valign="top" style="padding:5px 8px 5px 0;"><span style="{{ $label }}">Airline</span><br>{{ $booking->airline?->name ?? '—' }}</td>
                            <td width="26%" valign="top" style="padding:5px 0;"><span style="{{ $label }}">Class</span><br>{{ lookup_label('booking_classes', $booking->booking_class) }}</td>
                        </tr>
                        <tr>
                            <td valign="top" style="padding:5px 8px 5px 0;">@if ($booking->baggage)<span style="{{ $label }}">Baggage</span><br>{{ $booking->baggage }}@endif</td>
                            <td valign="top" style="padding:5px 8px 5px 0;"><span style="{{ $label }}">Your agent</span><br>{{ $booking->creator?->name ?? '—' }}</td>
                            <td valign="top" style="padding:5px 0;"><span style="{{ $label }}">Payment due</span><br>{{ $paid ? 'Paid' : fmt_date($booking->due_date) }}</td>
                        </tr>
                    </table>
                </td>
            </tr></table>

            {!! $gap(18) !!}
            <p style="{{ $section }}">Passengers</p>
            {!! $gap(8) !!}
            <table {!! $table !!} width="100%" style="width:100%;border-collapse:collapse;border:1px solid {{ $edge }};">
                <tr>
                    @foreach (['Title', 'First name', 'Middle name', 'Surname', 'Age'] as $heading)
                        <td bgcolor="{{ $navy }}" style="{{ $head }}">{{ $heading }}</td>
                    @endforeach
                    <td bgcolor="{{ $navy }}" align="right" style="{{ $head }}text-align:right;">Amount</td>
                </tr>
                @foreach ($booking->passengers as $passenger)
                    <tr>
                        <td style="{{ $cell }}">{{ lookup_label('titles', $passenger->title) }}</td>
                        <td style="{{ $cell }}">{{ $passenger->first_name }}</td>
                        <td style="{{ $cell }}">{{ $passenger->middle_name ?: '—' }}</td>
                        <td style="{{ $cell }}">{{ $passenger->surname }}</td>
                        <td style="{{ $cell }}">{{ $ageGroups[$passenger->id] }}</td>
                        <td align="right" style="{{ $cell }}text-align:right;">{{ money($passenger->total()) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td colspan="5" bgcolor="#e1ecff" style="{{ $cell }}background-color:#e1ecff;font-weight:bold;">Grand total</td>
                    <td align="right" bgcolor="#e1ecff" style="{{ $cell }}background-color:#e1ecff;font-weight:bold;text-align:right;">{{ money($booking->sale_price) }}</td>
                </tr>
            </table>

            {!! $gap(14) !!}
            <table {!! $table !!} width="100%" style="width:100%;border-collapse:collapse;border:1px solid {{ $edge }};"><tr>
                <td width="33%" valign="top" style="padding:11px 16px;"><span style="{{ $label }}">Total</span><br><b style="font-size:17px;">{{ money($booking->sale_price) }}</b></td>
                <td width="33%" valign="top" style="padding:11px 16px;"><span style="{{ $label }}">Received</span><br><b style="font-size:17px;">{{ money($booking->received_total) }}</b></td>
                <td width="34%" valign="top" bgcolor="{{ $paid ? '#e6f6ec' : '#fff4dd' }}" style="padding:11px 16px;background-color:{{ $paid ? '#e6f6ec' : '#fff4dd' }};color:{{ $paid ? '#0e6b32' : '#8a5300' }};">
                    <span style="{{ $label }}color:inherit;">{{ $paid ? 'Remaining' : 'Remaining to pay' }}</span><br><b style="font-size:17px;">{{ money($remaining) }}</b>
                </td>
            </tr></table>

            @if ($emailItems !== [])
                {!! $gap(18) !!}
                <p style="{{ $section }}">Flight itinerary</p>
                {!! $gap(8) !!}
                @foreach ($emailItems as $item)
                    @switch($item['type'])
                        @case('flight')
                            <table {!! $table !!} width="100%" style="width:100%;border-collapse:collapse;border:1px solid {{ $edge }};border-left:4px solid #2f6fed;">
                                <tr>
                                    <td bgcolor="{{ $pale }}" valign="middle" style="background-color:{{ $pale }};padding:7px 12px;font-weight:bold;">@if ($item['logo'] !== '')<img src="{{ $item['logo'] }}" height="20" alt="" style="height:20px;border:0;vertical-align:middle;">&nbsp;&nbsp;@endif{{ $item['text'] ?: 'Flight' }}</td>
                                    <td bgcolor="{{ $pale }}" align="right" valign="middle" style="background-color:{{ $pale }};padding:7px 12px;text-align:right;color:{{ $muted }};">{{ $item['duration'] }}</td>
                                </tr>
                                <tr>
                                    <td width="50%" valign="top" style="padding:9px 12px;"><span style="{{ $label }}">Departs</span><br><b style="font-size:14px;color:{{ $navy }};">{{ $item['depart_time'] }}</b><br>{{ $item['depart'] }}</td>
                                    <td width="50%" valign="top" style="padding:9px 12px;"><span style="{{ $label }}">Arrives</span><br><b style="font-size:14px;color:{{ $navy }};">{{ $item['arrive_time'] }}</b><br>{{ $item['arrive'] }}</td>
                                </tr>
                            </table>
                            {!! $gap(9) !!}
                            @break
                        @case('leg')
                            <p style="margin:4px 0 0;font-weight:bold;">{{ $item['text'] }}</p>
                            {!! $gap(8) !!}
                            @break
                        @case('transit')
                            <table {!! $table !!} width="100%" style="width:100%;border-collapse:collapse;"><tr>
                                <td align="center" bgcolor="#f8fbff" style="background-color:#f8fbff;border:1px dashed #bcd2f3;padding:5px 12px;text-align:center;font-size:11px;color:{{ $muted }};">{{ $item['text'] }}</td>
                            </tr></table>
                            {!! $gap(9) !!}
                            @break
                        @case('image')
                            <div style="padding-bottom:8px;"><img src="{{ $item['logo'] }}" width="620" alt="Flight details" style="width:100%;max-width:620px;border:0;"></div>
                            @break
                        @default
                            <div style="padding-bottom:5px;">{{ $item['text'] }}</div>
                    @endswitch
                @endforeach
            @endif

            @if ($terms !== [])
                {!! $gap(22) !!}
                <p style="margin:0;font-size:19px;font-weight:bold;color:{{ $navy }};">Booking Terms &amp; Conditions</p>
                @foreach ($terms as $termSection)
                    @if ($termSection['heading'] !== '')<div style="font-size:12px;font-weight:bold;padding:10px 0 2px;">{{ $termSection['heading'] }}</div>@endif
                    @foreach ($termSection['paragraphs'] as $paragraph)<div style="font-size:11px;color:#33435f;padding-bottom:3px;">{{ $paragraph }}</div>@endforeach
                @endforeach
            @endif
        </td>
    </tr>
    <tr>
        <td align="center" style="border-top:1px solid {{ $edge }};padding:12px 26px 14px;text-align:center;color:{{ $muted }};font-size:10px;">
            <b style="color:{{ $navy }};">{{ \App\Support\Branding::name() }}</b>@foreach (\App\Support\Branding::contacts() as $contact) &nbsp;|&nbsp; {{ $contact }}@endforeach
        </td>
    </tr>
</table>
