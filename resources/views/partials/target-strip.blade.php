{{-- Target progress strip: target, achieved this month, remaining, progress bar. Shown on the dashboard and in the booking area. --}}
@php
    $hasProfitTarget = $target['target_profit'] !== null;
    $hasAnyTarget = $target['target'] !== null;
    $percent = min(100, $target['percent']);
@endphp
<section class="glass-card target-strip" data-anim="fade-up" aria-label="Target progress">
    @if (! $hasAnyTarget)
        <dl><dt>Target</dt><dd>Not set</dd></dl>
        <dl><dt>Profit this month</dt><dd>{{ money($target['profit']) }}</dd></dl>
        <dl><dt>Bookings this month</dt><dd>{{ $target['bookings'] }}</dd></dl>
        <div class="target-progress"><small><span>No target has been set for you yet.</span></small></div>
    @else
        <dl>
            <dt>Target</dt>
            <dd>{{ $hasProfitTarget ? money($target['target_profit']) : $target['target_bookings'].' bookings' }}</dd>
        </dl>
        <dl>
            <dt>Achieved this month</dt>
            <dd>{{ $hasProfitTarget ? money($target['profit']) : $target['bookings'].' bookings' }}</dd>
        </dl>
        <dl>
            <dt>Remaining</dt>
            <dd>{{ $hasProfitTarget ? money($target['remaining_profit']) : $target['remaining_bookings'].' bookings' }}</dd>
        </dl>
        <div class="target-progress">
            <span @class(['climb-plane', 'is-reached' => $target['reached']])><x-icon name="send" /></span>
            <span class="progress-track"><span @class(['progress-fill', 'fill-green' => $target['reached']]) style="width: {{ $percent }}%"></span></span>
            <small>
                <span><span data-count-to="{{ $target['percent'] }}" data-decimals="1" data-suffix="%">{{ $target['percent'] }}%</span> of target</span>
                @if ($target['reached'])<span class="text-success">Target reached</span>@endif
            </small>
        </div>
    @endif
</section>
