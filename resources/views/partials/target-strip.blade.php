{{-- Target progress: the bookings target and the profit target as two tiles, each with what is achieved, a progress bar and what is left. Shown on the dashboard, in the booking area and on an agent's performance page. --}}
@php
    $count = fn ($number): string => (int) $number.' '.str('booking')->plural((int) $number);
    $rows = [];
    if ($target['target'] !== null) {
        $extraBookings = $target['bookings'] - (int) $target['target_bookings'];
        $extraProfit = $target['target_profit'] === null ? null : \App\Support\Money::sub($target['profit'], $target['target_profit']);
        $rows = [
            ['kind' => 'bookings', 'icon' => 'plane', 'label' => 'Bookings target', 'set' => $target['target_bookings'] !== null,
                'target' => $count($target['target_bookings']), 'achieved' => $count($target['bookings']),
                'remaining' => $count($target['remaining_bookings']), 'percent' => $target['bookings_percent'],
                'extra' => $extraBookings > 0 ? $count($extraBookings) : null],
            ['kind' => 'profit', 'icon' => 'coins', 'label' => 'Profit target', 'set' => $target['target_profit'] !== null,
                'target' => money($target['target_profit']), 'achieved' => money($target['profit']),
                'remaining' => money($target['remaining_profit']), 'percent' => $target['profit_percent'],
                'extra' => $extraProfit !== null && \App\Support\Money::isPositive($extraProfit) ? money($extraProfit) : null],
        ];
    }
@endphp
<section @class(['glass-card', 'target-strip', 'has-lines' => $rows !== []]) data-anim="fade-up" aria-label="Target progress">
    @if ($rows === [])
        <dl><dt>Target</dt><dd>Not set</dd></dl>
        <dl><dt>Profit this month</dt><dd>{{ money($target['profit']) }}</dd></dl>
        <dl><dt>Bookings this month</dt><dd>{{ $target['bookings'] }}</dd></dl>
        <div class="target-progress"><small><span>No target has been set for you yet.</span></small></div>
    @else
        <div class="target-tiles">
            @foreach ($rows as $row)
                @php($reached = $row['set'] && $row['percent'] >= 100)
                <div @class(['target-tile', 'is-'.$row['kind'], 'is-reached' => $reached])>
                    <div class="target-head">
                        <span class="target-icon"><x-icon :name="$row['icon']" /></span>
                        <div class="target-title">
                            <h3>{{ $row['label'] }}</h3>
                            <p>{{ $row['set'] ? 'Goal: '.$row['target'] : 'Not set' }}</p>
                        </div>
                        @if ($row['set'])
                            <span class="target-percent" data-count-to="{{ $row['percent'] }}" data-decimals="1" data-suffix="%">{{ $row['percent'] }}%</span>
                        @endif
                    </div>

                    <div class="target-value">
                        <small>Achieved this month</small>
                        <strong>{{ $row['achieved'] }}</strong>
                    </div>

                    @if ($row['set'])
                        <span class="progress-track"><span @class(['progress-fill', 'fill-green' => $reached]) style="width: {{ min(100, $row['percent']) }}%"></span></span>
                        <p class="target-status">
                            @if ($reached)
                                <span class="target-chip"><span class="climb-plane is-reached"><x-icon name="send" /></span>Target reached</span>
                                @if ($row['extra'])<span>{{ $row['extra'] }} above goal</span>@endif
                            @else
                                <span>{{ $row['remaining'] }} remaining</span>
                            @endif
                        </p>
                    @else
                        <p class="target-status"><span>No {{ strtolower($row['label']) }} this month.</span></p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</section>
