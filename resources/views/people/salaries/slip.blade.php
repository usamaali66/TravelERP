{{-- The slip lines: money in, money out, net (PKR without decimals, GBP beside it). --}}
<section class="glass-card slip" data-anim="slide-left">
    <h2>{{ $title ?? 'Salary slip' }}</h2>
    <h3 class="mt">Money in</h3>
    <dl class="money-lines" data-anim-stagger>
        @foreach (collect($lines)->where('kind', 'in') as $line)
            <div><dt>{{ $line['label'] }}@if (! empty($line['meta']['days'])) <small class="muted">({{ $line['meta']['days'] }} days)</small>@endif</dt><dd>{{ money($line['amount'], 'PKR', 0) }}</dd></div>
        @endforeach
        <div class="is-total"><dt>Total in</dt><dd data-count-to="{{ $totalIn }}" data-prefix="PKR ">{{ money($totalIn, 'PKR', 0) }}</dd></div>
    </dl>
    <h3>Money out</h3>
    <dl class="money-lines" data-anim-stagger>
        @forelse (collect($lines)->where('kind', 'out') as $line)
            <div><dt>{{ $line['label'] }}@if (! empty($line['meta']['days'])) <small class="muted">({{ $line['meta']['days'] }} days{{ isset($line['meta']['lates']) ? ', '.$line['meta']['lates'].' lates' : '' }})</small>@endif</dt><dd>{{ money($line['amount'], 'PKR', 0) }}</dd></div>
        @empty
            <div><dt class="muted">No deductions</dt><dd></dd></div>
        @endforelse
        <div class="is-total"><dt>Total out</dt><dd data-count-to="{{ $totalOut }}" data-prefix="PKR ">{{ money($totalOut, 'PKR', 0) }}</dd></div>
    </dl>
    <div class="net-reveal is-in net-box">
        <span>Net salary</span>
        <strong data-count-to="{{ $net }}" data-prefix="PKR ">{{ money($net, 'PKR', 0) }}</strong>
        <small>{{ $netGbp !== null ? '≈ '.money($netGbp) : 'GBP not available (no PKR rate)' }}</small>
    </div>
</section>
