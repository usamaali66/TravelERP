@props(['id', 'type' => 'line', 'labels' => [], 'datasets' => [], 'tall' => false, 'currency' => null, 'suffix' => '', 'summary' => 'Chart'])
{{--
    Chart.js chart (served locally). Lines draw left to right, bars grow from the baseline.
    datasets: [['label' => 'Profit', 'data' => [...], 'tone' => 'primary|sky|muted|target', 'fill' => bool]]
--}}
<div @class(['chart-box', 'tall' => $tall])>
    <canvas id="{{ $id }}" role="img" aria-label="{{ $summary }}"
        data-chart="{{ $type }}"
        data-labels='@json($labels)'
        data-datasets='@json($datasets)'
        data-currency="{{ $currency }}"
        data-suffix="{{ $suffix }}"></canvas>
</div>

@once
    @push('scripts')
        <script src="{{ asset('assets/vendor/chartjs/chart.umd.min.js') }}"></script>
        <script src="{{ asset_v('assets/app/charts.js') }}"></script>
    @endpush
@endonce
