{{-- Target progress strip: the bookings target and the profit target, each with achieved, remaining and a progress bar. Shown on the dashboard and in the booking area. --}}
@php
    $count = fn ($number): string => (int) $number.' '.str('booking')->plural((int) $number);
    $rows = $target['target'] === null ? [] : [
        ['label' => 'Bookings target', 'set' => $target['target_bookings'] !== null,
            'target' => $count($target['target_bookings']), 'achieved' => $count($target['bookings']),
            'remaining' => $count($target['remaining_bookings']), 'percent' => $target['bookings_percent']],
        ['label' => 'Profit target', 'set' => $target['target_profit'] !== null,
            'target' => money($target['target_profit']), 'achieved' => money($target['profit']),
            'remaining' => money($target['remaining_profit']), 'percent' => $target['profit_percent']],
    ];
@endphp
<section @class(['glass-card', 'target-strip', 'has-lines' => $rows !== []]) data-anim="fade-up" aria-label="Target progress">
    @if ($rows === [])
        <dl><dt>Target</dt><dd>Not set</dd></dl>
        <dl><dt>Profit this month</dt><dd>{{ money($target['profit']) }}</dd></dl>
        <dl><dt>Bookings this month</dt><dd>{{ $target['bookings'] }}</dd></dl>
        <div class="target-progress"><small><span>No target has been set for you yet.</span></small></div>
    @else
        @foreach ($rows as $row)
            <div class="target-line">
                <dl><dt>{{ $row['label'] }}</dt><dd>{{ $row['set'] ? $row['target'] : 'Not set' }}</dd></dl>
                <dl><dt>Achieved this month</dt><dd>{{ $row['achieved'] }}</dd></dl>
                <dl><dt>Remaining</dt><dd>{{ $row['set'] ? $row['remaining'] : '—' }}</dd></dl>
                <div class="target-progress">
                    @if ($row['set'])
                        <span @class(['climb-plane', 'is-reached' => $row['percent'] >= 100])><x-icon name="send" /></span>
                        <span class="progress-track"><span @class(['progress-fill', 'fill-green' => $row['percent'] >= 100]) style="width: {{ min(100, $row['percent']) }}%"></span></span>
                        <small>
                            <span><span data-count-to="{{ $row['percent'] }}" data-decimals="1" data-suffix="%">{{ $row['percent'] }}%</span> of target</span>
                            @if ($row['percent'] >= 100)<span class="text-success">Target reached</span>@endif
                        </small>
                    @else
                        <small><span>No {{ strtolower($row['label']) }} this month.</span></small>
                    @endif
                </div>
            </div>
        @endforeach
    @endif
</section>
