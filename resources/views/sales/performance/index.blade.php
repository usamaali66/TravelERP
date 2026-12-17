@extends('layouts.app')
@section('title', 'Performance')

@section('content')
    <x-page-header title="Performance" :crumbs="['Performance' => null]">
        @perm('target', 'view')
            <x-button variant="secondary" icon="target" :href="route('sales.targets.index')">Targets</x-button>
        @endperm
    </x-page-header>

    @if ($onlySelf)
        <div class="alert alert-info mb"><x-icon name="info" /><span>You see your own numbers only.</span></div>
    @endif

    <x-card :flush="true" class="c-resource">
        <form method="GET" class="c-toolbar" data-no-guard>
            <label class="c-filter"><span>Period</span>
                <select name="period" data-toggle-target="#custom-range" data-toggle-value="custom">
                    @foreach ($periods as $key => $label)<option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>@endforeach
                </select>
            </label>
            <span id="custom-range" class="row">
                <label class="c-filter"><span>From</span><input type="date" name="from" value="{{ request('from') }}"></label>
                <label class="c-filter"><span>To</span><input type="date" name="to" value="{{ request('to') }}"></label>
            </span>
            <x-button type="submit" variant="secondary" icon="filter">Apply</x-button>
            <span class="muted" style="margin-left:auto">Bookings by booking date, profit by issue date: {{ $totals['bookings'] }} bookings · {{ money($totals['profit']) }} profit</span>
        </form>

        <x-table :rows="collect($rows)" empty="No agents to show" minWidth="1050">
            <x-slot:head>
                <x-th>#</x-th>
                <x-th sort="name">Agent</x-th>
                <x-th sort="inquiries" numeric>Inquiries</x-th>
                <x-th sort="bookings" numeric>Bookings</x-th>
                <x-th sort="conversion" numeric>Conversion</x-th>
                <x-th sort="sale" numeric>Sale</x-th>
                <x-th sort="profit" numeric>Profit</x-th>
                <x-th sort="margin" numeric>Margin</x-th>
                <x-th sort="followups_done" numeric>Calls done</x-th>
                <x-th sort="followups_missed" numeric>Calls missed</x-th>
                <x-th>Profit share</x-th>
            </x-slot:head>
            @php($maxProfit = max(1, ...array_map(fn ($r) => (float) $r['profit'], $rows ?: [['profit' => 1]])))
            @foreach ($rows as $i => $row)
                <tr @class(['rank-slide', 'row-top' => $row['top'], 'row-bottom' => $row['bottom']]) style="--i: {{ $i }}">
                    <td>
                        @if ($row['top'] && $row['rank'] <= 3)
                            <span class="medal medal-{{ $row['rank'] }}" title="Top performer">{{ $row['rank'] }}</span>
                        @else
                            {{ $row['rank'] }}
                        @endif
                    </td>
                    <td><a class="table-link" href="{{ route('sales.performance.agent', $row['id']) }}">{{ $row['name'] }}</a>
                        @if ($row['bottom'])<small class="c-cell-note text-danger">Needs support</small>@endif</td>
                    <td class="num">{{ $row['inquiries'] }}</td>
                    <td class="num">{{ $row['bookings'] }}</td>
                    <td class="num">{{ $row['conversion'] }}%<small class="c-cell-note">{{ $row['converted'] }} from inquiries</small></td>
                    <td class="num">{{ money($row['sale']) }}</td>
                    <td class="num"><strong>{{ money($row['profit']) }}</strong></td>
                    <td class="num">{{ $row['margin'] }}%</td>
                    <td class="num">{{ $row['followups_done'] }}</td>
                    <td class="num">{{ $row['followups_missed'] }}</td>
                    <td style="min-width:140px"><span class="progress-track"><span class="progress-fill" style="width: {{ max(0, (float) $row['profit']) / $maxProfit * 100 }}%"></span></span></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>

    @if ($selected && $graph)
        <x-card class="mt" title="Graph" data-graph data-graph-url="{{ route('sales.performance.graph') }}">
            <x-slot:actions>
                @if (! $onlySelf)
                    <select class="perm-scope" data-graph-agent aria-label="Agent">
                        @foreach ($agents as $agent)<option value="{{ $agent->id }}" @selected($agent->id === $selected->id)>{{ $agent->name }}</option>@endforeach
                    </select>
                @else
                    <input type="hidden" data-graph-agent value="{{ $selected->id }}">
                @endif
                <select class="perm-scope" data-graph-metric aria-label="Metric">
                    @foreach ($metrics as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
                <div class="choice-row" role="group" aria-label="Period">
                    @foreach (['month' => 'Month', '6months' => '6 months', 'year' => 'Year'] as $key => $label)
                        <label class="choice-pill"><input type="radio" name="graph_period" value="{{ $key }}" @checked($key === 'month') data-graph-period><span>{{ $label }}</span></label>
                    @endforeach
                </div>
            </x-slot:actions>
            <x-chart id="performance-graph" type="line" :tall="true" currency="GBP" :labels="$graph['labels']" summary="Performance graph"
                :datasets="array_values(array_filter([
                    ['label' => $selected->name, 'data' => $graph['values'], 'tone' => 'primary', 'fill' => true],
                    array_filter($graph['target']) ? ['label' => 'Target', 'data' => $graph['target'], 'tone' => 'target'] : null,
                ]))" />
        </x-card>
    @endif
@endsection

@push('scripts')
    <script>
        /* Switching agent, metric or period morphs the line instead of reloading the page. */
        (function () {
            var card = document.querySelector('[data-graph]');
            if (!card) { return; }
            function load() {
                var params = new URLSearchParams();
                params.set('agent', card.querySelector('[data-graph-agent]').value);
                params.set('metric', card.querySelector('[data-graph-metric]').value);
                params.set('period', (card.querySelector('[data-graph-period]:checked') || {}).value || 'month');
                var canvas = document.getElementById('performance-graph');
                canvas.setAttribute('data-currency', ['profit', 'sale'].indexOf(params.get('metric')) >= 0 ? 'GBP' : '');
                canvas.setAttribute('data-suffix', params.get('metric') === 'conversion' ? '%' : '');
                YF.request(card.getAttribute('data-graph-url') + '?' + params.toString()).then(function (res) {
                    if (res.ok && window.YF.charts) { YF.charts.update('performance-graph', res.data.labels, res.data.datasets); }
                });
            }
            card.addEventListener('change', function (e) { if (e.target.matches('[data-graph-agent], [data-graph-metric], [data-graph-period]')) { load(); } });
        })();
    </script>
@endpush
