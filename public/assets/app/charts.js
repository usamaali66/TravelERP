/*
 * Chart.js wiring for <x-chart>. Colours come from the theme tokens, so re-colouring theme.css
 * re-colours every chart. Lines draw left to right, bars grow from the baseline, rings sweep.
 * API: YF.charts.update(id, labels, datasets) morphs an existing chart to new data.
 */
(function () {
  'use strict';
  if (!window.Chart) { return; }

  var YF = window.YF = window.YF || {};
  var css = getComputedStyle(document.documentElement);
  var token = function (name, fallback) { return (css.getPropertyValue(name) || fallback).trim(); };
  var tones = {
    primary: token('--primary', '#2f6fed'),
    sky: token('--sky', '#5ab4ff'),
    muted: '#9db1d1',
    target: token('--success', '#16a34a'),
    danger: token('--danger', '#e5484d'),
    warning: token('--warning', '#f59e0b')
  };
  var ink = token('--ink', '#0f1f3d');
  var inkMuted = token('--ink-muted', '#5b6b86');
  var border = token('--border', '#dbe7f7');
  var off = function () { return YF.anim && YF.anim.isOff(); };
  var registry = {};

  Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
  Chart.defaults.font.size = 12;
  Chart.defaults.color = inkMuted;

  function hexToRgba(hex, alpha) {
    var h = hex.replace('#', '');
    if (h.length === 3) { h = h.split('').map(function (c) { return c + c; }).join(''); }
    var n = parseInt(h, 16);
    return 'rgba(' + ((n >> 16) & 255) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + alpha + ')';
  }

  function formatter(canvas) {
    return function (value) {
      // Read on every call: switching the metric changes what the numbers are.
      var currency = canvas.getAttribute('data-currency') || '';
      var suffix = canvas.getAttribute('data-suffix') || '';
      var text = Number(value).toLocaleString('en-GB', { maximumFractionDigits: 2 });
      return (currency ? currency + ' ' : '') + text + suffix;
    };
  }

  function buildDatasets(type, raw, canvas) {
    return raw.map(function (set) {
      var colour = tones[set.tone] || tones.primary;
      var isTarget = set.tone === 'target';
      if (type === 'doughnut') {
        return { label: set.label, data: set.data, backgroundColor: (set.tones || ['primary', 'sky', 'muted', 'target']).map(function (t) { return tones[t] || tones.primary; }), borderWidth: 0, hoverOffset: 4 };
      }
      if (type === 'bar') {
        return { label: set.label, data: set.data, backgroundColor: hexToRgba(colour, .85), hoverBackgroundColor: colour, borderRadius: 7, maxBarThickness: 26 };
      }
      var dataset = {
        label: set.label, data: set.data, borderColor: colour, borderWidth: isTarget ? 2 : 2.5, tension: .38,
        cubicInterpolationMode: 'monotone', // the curve never dips below or rises above the real figures
        // A line with a single month (a target set only recently) has nothing to join, so it gets a dot.
        pointRadius: set.data.filter(function (v) { return v !== null; }).length === 1 ? 5 : 0, pointHoverRadius: 4, pointBackgroundColor: colour, fill: !!set.fill,
        borderDash: isTarget || set.dashed ? [6, 6] : [], order: isTarget ? 0 : 1
      };
      if (set.fill) {
        var ctx = canvas.getContext('2d');
        var gradient = ctx.createLinearGradient(0, 0, 0, canvas.parentNode.clientHeight || 240);
        gradient.addColorStop(0, hexToRgba(colour, .28));
        gradient.addColorStop(1, hexToRgba(colour, 0));
        dataset.backgroundColor = gradient;
      }
      return dataset;
    });
  }

  /* Line charts draw themselves left to right; the target line draws in last. */
  function drawAnimation(pointCount) {
    if (off()) { return false; }
    var total = 900;
    var step = total / Math.max(1, pointCount);
    var previousY = function (ctx) {
      if (ctx.index === 0) { return ctx.chart.scales.y.getPixelForValue(0); }
      var meta = ctx.chart.getDatasetMeta(ctx.datasetIndex).data[ctx.index - 1];
      return meta ? meta.getProps(['y'], true).y : ctx.chart.scales.y.getPixelForValue(0);
    };
    var delay = function (ctx) {
      if (ctx.type !== 'data' || ctx.xStarted) { return 0; }
      ctx.xStarted = true;
      var isTarget = ctx.dataset && ctx.dataset.order === 0;
      return ctx.index * step + (isTarget ? total * .6 : 0);
    };
    return {
      x: { type: 'number', easing: 'linear', duration: step, from: NaN, delay: delay },
      y: { type: 'number', easing: 'linear', duration: step, from: previousY, delay: function (ctx) { if (ctx.type !== 'data' || ctx.yStarted) { return 0; } ctx.yStarted = true; var isTarget = ctx.dataset && ctx.dataset.order === 0; return ctx.index * step + (isTarget ? total * .6 : 0); } }
    };
  }

  /* Booking counts are whole numbers: no half steps on the scale. */
  function wholeNumbers(canvas) {
    return canvas.getAttribute('data-currency') || canvas.getAttribute('data-suffix') ? undefined : 0;
  }

  function create(canvas) {
    var type = canvas.getAttribute('data-chart') || 'line';
    var labels = JSON.parse(canvas.getAttribute('data-labels') || '[]');
    var raw = JSON.parse(canvas.getAttribute('data-datasets') || '[]');
    var format = formatter(canvas);
    var isRing = type === 'doughnut';

    var options = {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: raw.length > 1 || isRing, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, boxHeight: 8, padding: 14, color: inkMuted } },
        tooltip: {
          backgroundColor: '#fff', titleColor: ink, bodyColor: inkMuted, borderColor: border, borderWidth: 1, padding: 10, cornerRadius: 12, boxPadding: 4,
          callbacks: { label: function (item) { return ' ' + (item.dataset.label || item.label) + ': ' + format(isRing ? item.parsed : item.parsed.y); } }
        }
      }
    };

    if (isRing) {
      options.cutout = '68%';
      options.animation = off() ? false : { animateRotate: true, duration: 900 };
    } else {
      options.scales = {
        x: { grid: { display: false }, border: { display: false }, ticks: { maxTicksLimit: 7, maxRotation: 0 } },
        y: { beginAtZero: true, grid: { color: hexToRgba(tones.primary, .08) }, border: { display: false }, ticks: { maxTicksLimit: 7, precision: wholeNumbers(canvas), callback: function (v) { return Number(v).toLocaleString('en-GB', { notation: 'compact' }); } } }
      };
      if (type === 'line') {
        options.animations = drawAnimation(labels.length) || undefined;
        if (off()) { options.animation = false; }
      } else {
        options.animation = off() ? false : { duration: 700, easing: 'easeOutQuart' };
      }
    }

    var chart = new Chart(canvas, { type: type, data: { labels: labels, datasets: buildDatasets(type, raw, canvas) }, options: options });
    registry[canvas.id] = { chart: chart, type: type, canvas: canvas };
    return chart;
  }

  /* Morph an existing chart to new data (month / 6 months / year switch). */
  function update(id, labels, raw) {
    var entry = registry[id];
    if (!entry) { return; }
    entry.chart.options.animations = undefined;
    entry.chart.options.animation = off() ? false : { duration: 650, easing: 'easeInOutCubic' };
    entry.chart.options.plugins.legend.display = raw.length > 1 || entry.type === 'doughnut';
    if (entry.chart.options.scales && entry.chart.options.scales.y) { entry.chart.options.scales.y.ticks.precision = wholeNumbers(entry.canvas); }
    entry.chart.data.labels = labels;
    entry.chart.data.datasets = buildDatasets(entry.type, raw, entry.canvas);
    entry.chart.update();
  }

  function boot() {
    var canvases = document.querySelectorAll('canvas[data-chart]');
    if (!('IntersectionObserver' in window)) { canvases.forEach(create); return; }
    // Build each chart when it scrolls into view so its draw animation is actually seen.
    var watcher = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting && !registry[entry.target.id]) { create(entry.target); watcher.unobserve(entry.target); }
      });
    }, { threshold: 0.15 });
    canvases.forEach(function (canvas) { watcher.observe(canvas); });
  }

  YF.charts = { update: update, create: create, tones: tones };
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
