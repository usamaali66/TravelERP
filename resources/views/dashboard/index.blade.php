@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
<div class="dashboard-view">
    <h1 class="sr-only">Dashboard</h1>

    @if ($showWidgets && $canBook)
        {{-- Target progress strip (NAV-07) and follow-up tags (NAV-08) --}}
        @if ($business || $target || $followUps)
            <div class="grid-2 mb">
                @if ($business)
                    @include('partials.business-strip', ['business' => $business])
                @elseif ($target)
                    @include('partials.target-strip', ['target' => $target])
                @endif
                @if ($followUps)
                    <section class="glass-card" data-anim="fade-up" data-anim-delay="1">
                        <div class="card-heading">
                            <h2>Follow-ups</h2>
                            <div class="row">
                                @perm('followup', 'create')
                                    <x-button variant="secondary" icon="phone" :href="route('sales.followups.create')">Schedule Call</x-button>
                                @endperm
                                <a class="text-link" href="{{ route('sales.followups.index') }}">Open list <x-icon name="arrow-right" /></a>
                            </div>
                        </div>
                        @include('partials.followup-tags', ['counts' => $followUps, 'active' => null])
                    </section>
                @endif
            </div>
        @endif

        <div class="overview-grid">
            {{-- Left: sales / profit and the profit trend --}}
            <div class="revenue-column">
                @if ($overall)
                    {{-- The Creator: the whole business, all time. --}}
                    <section class="glass-card sales-summary lift" data-anim="fade-up">
                        <div class="sales-label">
                            <span class="icon-tile tile-primary"><x-icon name="coins" /></span>
                            <h2>Total Sales <span>(Overall)</span></h2>
                            <span class="sales-live" title="All bookings"><x-icon name="chart" /></span>
                        </div>
                        <div class="sales-total">
                            <strong data-count-to="{{ $overall['sale'] }}" data-decimals="2" data-prefix="GBP ">{{ money($overall['sale']) }}</strong>
                        </div>
                        <div class="sales-change">
                            <span class="muted">All agents, all months</span>
                        </div>
                        <div class="sales-substats">
                            <div><strong data-count-to="{{ $overall['count'] }}">{{ $overall['count'] }}</strong><span>Bookings</span></div>
                            <div><strong>{{ money($overall['profit']) }}</strong><span>Profit</span></div>
                            <div><strong>{{ $overall['margin'] }}%</strong><span>Margin</span></div>
                        </div>
                    </section>
                @else
                <section class="glass-card sales-summary lift" data-anim="fade-up">
                    <div class="sales-label">
                        <span class="icon-tile tile-primary"><x-icon name="coins" /></span>
                        <h2>Total Sales <span>({{ $monthLabel }})</span></h2>
                        <span class="sales-live" title="This month so far"><x-icon name="chart" /></span>
                    </div>
                    <div class="sales-total">
                        <strong data-count-to="{{ $sales['sale'] }}" data-decimals="2" data-prefix="GBP ">{{ money($sales['sale']) }}</strong>
                        <div class="mini-bars" aria-hidden="true">
                            @php($peak = max(1, max($trend['current'] ?: [0])))
                            @foreach (array_slice($trend['current'], -14) as $i => $value)
                                <i data-grow="y" style="height: {{ max(8, round($value / $peak * 100)) }}%; --anim-step: {{ $i }}"></i>
                            @endforeach
                        </div>
                    </div>
                    <div class="sales-change">
                        @if ($sales['change'])
                            <span @class(['trend', 'up' => $sales['change']['up'], 'down' => ! $sales['change']['up']])>
                                <x-icon :name="$sales['change']['up'] ? 'arrow-up' : 'arrow-down'" /> {{ $sales['change']['value'] }}%
                            </span>
                            vs previous month
                        @else
                            <span class="muted">No sales last month to compare with</span>
                        @endif
                    </div>
                    <div class="sales-substats">
                        <div><strong data-count-to="{{ $sales['count'] }}">{{ $sales['count'] }}</strong><span>Bookings</span></div>
                        <div><strong>{{ money($sales['profit']) }}</strong><span>Profit</span></div>
                        <div><strong>{{ $sales['margin'] }}%</strong><span>Margin</span></div>
                    </div>
                </section>
                @endif

                <section class="glass-card revenue-card lift" data-anim="fade-up" data-anim-delay="2">
                    <div class="card-heading"><h2>Profit Trend</h2></div>
                    <div class="chart-legend">
                        <span><i class="legend-dot amber"></i>This month</span>
                        <span><i class="legend-dot pale"></i>Last month</span>
                        @if (Route::has('sales.performance.index') && auth()->user()->canDo('performance'))
                            <a class="icon-button chart-detail" href="{{ route('sales.performance.index') }}" aria-label="Open performance">↗</a>
                        @endif
                    </div>
                    <div class="chart-frame revenue-plot">
                        <x-chart id="profit-trend" type="line" currency="GBP" :labels="$trend['labels']"
                            summary="Daily profit this month compared with last month"
                            :datasets="[
                                ['label' => 'This month', 'data' => $trend['current'], 'tone' => 'primary', 'fill' => true],
                                ['label' => 'Last month', 'data' => $trend['previous'], 'tone' => 'sky', 'dashed' => true],
                            ]" />
                    </div>
                </section>
            </div>

            {{-- Centre: greeting, hero travel scene, four stat tiles --}}
            <section class="warehouse-section">
                <section class="store-live" data-anim="fade-up" data-anim-delay="1">
                    <div class="live-greeting">
                        <x-icon :name="$isNight ? 'moon' : 'sun'" @class(['greeting-icon', 'is-night' => $isNight]) data-anim="float" />
                        <div>
                            <strong>{{ $greeting }}, {{ \Illuminate\Support\Str::before($user->name, ' ') }}</strong>
                            <span>{{ setting('company_name', 'Your Flight Hub Ltd') }}, in motion.</span>
                        </div>
                    </div>
                    <div class="live-update">
                        <div class="live-message">
                            <span class="live-event-icon"><x-icon name="plane" /></span>
                            <div>
                                <strong>{{ $reminderCount }} {{ \Illuminate\Support\Str::plural('flight', $reminderCount) }} in the next 1–3 days</strong>
                                <span>{{ $due['count'] }} overdue {{ \Illuminate\Support\Str::plural('payment', $due['count']) }} to collect</span>
                            </div>
                        </div>
                    </div>
                </section>

                <div class="hero-scene">
                    <x-scenes.hero :night="$isNight" />
                </div>

                <div class="overview-metrics" data-anim-stagger>
                    @foreach ([
                        ['Bookings', 'plane', 'tile-primary', $tiles['bookings'], 0, '', ''],
                        ['Customers', 'users', 'tile-neutral', $tiles['customers'], 0, '', ''],
                        ['Returning', 'refresh', 'tile-neutral', $tiles['returning'], 1, '', '%'],
                        ['Avg. profit', 'coins', 'tile-primary', $tiles['average_profit'], 2, 'GBP ', ''],
                    ] as [$label, $icon, $tile, $metric, $decimals, $prefix, $suffix])
                        <div class="metric-card" role="group" aria-label="{{ $label }}">
                            <span class="icon-tile {{ $tile }}"><x-icon :name="$icon" /></span>
                            <div class="metric-copy">
                                <span>{{ $label }}</span>
                                <div>
                                    <strong data-count-to="{{ $metric['value'] }}" data-decimals="{{ $decimals }}" data-prefix="{{ $prefix }}" data-suffix="{{ $suffix }}">{{ $prefix }}{{ number_format((float) $metric['value'], $decimals) }}{{ $suffix }}</strong>
                                    @if ($metric['change'])
                                        <small @class(['trend', 'up' => $metric['change']['up'], 'down' => ! $metric['change']['up']])>
                                            <x-icon :name="$metric['change']['up'] ? 'arrow-up' : 'arrow-down'" />{{ $metric['change']['value'] }}%
                                        </small>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Right: due-date alerts, upcoming flights, payment sources --}}
            <div class="operations-column">
                <div class="operations-pair">
                    <section class="glass-card due-card lift" data-anim="fade-up" data-anim-delay="2">
                        <div class="card-heading">
                            <h2>Due-date alerts</h2>
                            <a class="text-link" href="{{ route('sales.bookings.index', ['list' => 'view', 'overdue' => 1]) }}">View all <x-icon name="arrow-right" /></a>
                        </div>
                        <div class="due-list">
                            @foreach ($due['groups'] as $group)
                                <div class="due-column">
                                <h3 class="due-group">{{ $group['label'] }} <x-badge :status="$group['total'] > 0 ? $group['tone'] : 'success'" @class(['pulse-soft' => $group['key'] === 'overdue' && $group['total'] > 0])>{{ $group['total'] }}</x-badge></h3>
                                @forelse ($group['bookings'] as $booking)
                                    <a class="due-row is-{{ $group['key'] }}" href="{{ route('sales.bookings.show', $booking) }}">
                                        <strong>{{ $booking->customer_name }}</strong>
                                        <span class="due-amount">{{ money($booking->remaining) }}</span>
                                        <small>{{ $group['key'] === 'upcoming' ? $booking->invoice_no : 'Call '.$booking->invoice_no.' and collect' }} · {{ $booking->phone ?: 'no number' }}</small>
                                        <small>Due {{ fmt_date($booking->due_date) }}{{ $booking->creator && $booking->creator->isNot($user) ? ' · '.$booking->creator->name : '' }}</small>
                                    </a>
                                @empty
                                    <p class="muted due-empty">None.</p>
                                @endforelse
                                </div>
                            @endforeach
                        </div>
                    </section>
                    <section class="glass-card shipments-card lift" data-anim="fade-up" data-anim-delay="3">
                        <div class="card-heading">
                            <h2>Upcoming Flights</h2>
                            <a class="text-link" href="{{ route('sales.bookings.index', ['list' => 'reminder']) }}">View all <x-icon name="arrow-right" /></a>
                        </div>
                        <div class="shipment-list">
                            @forelse ($upcoming as $booking)
                                @php($days = (int) company_today()->diffInDays($booking->departure_date, false))
                                <a class="shipment-row" href="{{ route('sales.bookings.show', $booking) }}">
                                    <x-icon name="plane" />
                                    <span>{{ $booking->invoice_no }} · {{ $booking->destination }}</span>
                                    <span @class(['badge', 'badge-danger pulse-fast' => $days <= 1, 'badge-warning pulse-soft' => $days > 1 && $days <= 3, 'badge-info' => $days > 3])>
                                        <span class="split-flap">{{ $days === 0 ? 'Today' : ($days === 1 ? 'Tomorrow' : 'In '.$days.' days') }}</span>
                                    </span>
                                    <small>{{ $booking->departure_date->format('d M') }}</small>
                                </a>
                            @empty
                                <p class="muted">No departures coming up.</p>
                            @endforelse
                        </div>
                    </section>
                </div>

                <section class="glass-card channels-card lift" data-anim="fade-up" data-anim-delay="4">
                    <div class="card-heading">
                        <h2>Payment Sources</h2>
                        <span class="muted">Received in {{ $monthLabel }}</span>
                    </div>
                    <div class="channels-list">
                        @foreach ($sources as $i => $source)
                            <div class="channel-row">
                                <span class="icon-tile {{ ['tile-primary', 'tile-success', 'tile-neutral', 'tile-info'][$i % 4] }}"><x-icon :name="['card', 'link', 'bank', 'wallet'][$i % 4]" /></span>
                                <span>{{ $source['label'] }}</span>
                                <strong data-count-to="{{ $source['percent'] }}" data-suffix="%">{{ $source['percent'] }}%</strong>
                                <span class="progress-track"><span class="progress-fill" style="width: {{ $source['percent'] }}%; --anim-step: {{ $i * 2 }}"></span></span>
                                <small data-count-to="{{ $source['amount'] }}" data-decimals="2" data-prefix="GBP ">{{ money($source['amount']) }}</small>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>
        </div>

        {{-- New bookings by the month they were created (NAV-06) and the booking pipeline --}}
        <div class="grid-side mt">
            <section class="glass-card" data-anim="fade-up" id="month-bookings">
                <div class="card-heading">
                    <div>
                        <h2>New Bookings <span>({{ $newBookings['month']->format('F Y') }})</span></h2>
                        <p class="muted">{{ $newBookings['bookings']->count() }} {{ \Illuminate\Support\Str::plural('booking', $newBookings['bookings']->count()) }} · {{ money($newBookings['total']) }}@if (! $newBookings['next']) · {{ $newBookings['today'] }} today @endif</p>
                    </div>
                    <div class="row month-nav">
                        <a class="secondary-button" href="{{ route('dashboard', ['month' => $newBookings['previous']], false) }}#month-bookings" aria-label="Previous month">‹</a>
                        <form method="GET" action="{{ route('dashboard', [], false) }}#month-bookings">
                            <input type="month" name="month" value="{{ $newBookings['month']->format('Y-m') }}" max="{{ company_today()->format('Y-m') }}" aria-label="Month" onchange="this.form.submit()">
                        </form>
                        @if ($newBookings['next'])
                            <a class="secondary-button" href="{{ route('dashboard', ['month' => $newBookings['next']], false) }}#month-bookings" aria-label="Next month">›</a>
                        @endif
                        <a class="text-link" href="{{ route('sales.bookings.index', ['list' => 'view', 'from' => $newBookings['from'], 'to' => $newBookings['to']]) }}">View all <x-icon name="arrow-right" /></a>
                    </div>
                </div>
                @if ($newBookings['bookings']->isEmpty())
                    <x-empty-state title="No bookings in this month" text="Bookings are listed under the month they were created." />
                @else
                    <div class="table-scroll month-scroll">
                        <table class="month-table">
                            <thead>
                                <tr><th scope="col">Booking</th><th scope="col">Customer / agent</th><th scope="col">Route</th><th scope="col" class="num">Sale price</th><th scope="col">Stage</th></tr>
                            </thead>
                            <tbody class="stagger-rows">
                                @foreach ($newBookings['bookings'] as $booking)
                                    <tr @class(['row-new' => $booking->created_at->gt(now()->subMinutes(10))])>
                                        <td class="nowrap"><a class="table-link" href="{{ route('sales.bookings.show', $booking) }}">{{ $booking->invoice_no }}</a><small>{{ $booking->created_at->copy()->timezone(company_tz())->format('d M') }}</small></td>
                                        <td>{{ $booking->customer_name }}<small>{{ $booking->creator?->name }}</small></td>
                                        <td>{{ $booking->route() }}</td>
                                        <td class="num nowrap"><strong>{{ money($booking->sale_price) }}</strong></td>
                                        <td><x-badge :status="$booking->stage->badge()">{{ $booking->stage->label() }}</x-badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="glass-card fulfillment-card lift" data-anim="fade-up" data-anim-delay="1">
                <div class="card-heading">
                    <h2>Booking Pipeline</h2>
                    <a class="text-link" href="{{ route('sales.bookings.index', ['list' => 'view']) }}">View all <x-icon name="arrow-right" /></a>
                </div>
                <div class="fulfillment-list">
                    @foreach ($pipeline as $i => $row)
                        <a class="fulfillment-row" href="{{ route('sales.bookings.index', ['list' => $row['stage'] === \App\Enums\BookingStage::Booking ? 'new' : $row['stage']->value]) }}">
                            <span class="icon-tile tile-{{ $row['stage']->badge() === 'info' ? 'primary' : $row['stage']->badge() }}"><x-icon :name="['plane', 'ticket', 'check'][$i]" /></span>
                            <span>{{ $row['stage']->label() }}</span>
                            <span class="progress-track"><span class="progress-fill {{ ['fill-blue', 'fill-amber', 'fill-green'][$i] }}" style="width: {{ $row['percent'] }}%; --anim-step: {{ $i * 2 }}"></span></span>
                            <strong data-count-to="{{ $row['count'] }}">{{ $row['count'] }}</strong>
                        </a>
                    @endforeach
                </div>
            </section>
        </div>

        {{-- Bottom: recent bookings, flight reminders, top destinations --}}
        <div class="activity-grid">
            <section class="glass-card recent-sales-card" data-anim="fade-up">
                <div class="card-heading">
                    <h2>Recent Bookings</h2>
                    <a class="text-link" href="{{ route('sales.bookings.index', ['list' => 'view']) }}">View all <x-icon name="arrow-right" /></a>
                </div>
                @if ($recent->isEmpty())
                    <x-empty-state title="No bookings yet" text="The latest bookings appear here." />
                @else
                    <div class="table-scroll">
                        <table>
                            <thead><tr><th scope="col">Invoice</th><th scope="col">Customer</th><th scope="col" class="num">Amount</th><th scope="col">Stage</th><th scope="col">Created</th></tr></thead>
                            <tbody class="stagger-rows">
                                @foreach ($recent as $booking)
                                    <tr>
                                        <td><a class="table-link" href="{{ route('sales.bookings.show', $booking) }}">{{ $booking->invoice_no }}</a></td>
                                        <td>{{ $booking->customer_name }}</td>
                                        <td class="num"><strong>{{ money($booking->sale_price) }}</strong></td>
                                        <td><x-badge :status="$booking->stage->badge()">{{ $booking->stage->label() }}</x-badge></td>
                                        <td class="muted">{{ $booking->created_at->diffForHumans(short: true) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="glass-card recent-deliveries-card" data-anim="fade-up" data-anim-delay="1">
                <div class="card-heading">
                    <h2>Flight Reminders</h2>
                    <a class="text-link" href="{{ route('sales.bookings.index', ['list' => 'reminder']) }}">View all <x-icon name="arrow-right" /></a>
                </div>
                @if ($reminders->isEmpty())
                    <x-empty-state title="No flights in the window" text="Bookings departing in 1 to 3 days are listed here." />
                @else
                    <div class="table-scroll">
                        <table>
                            <thead><tr><th scope="col">Invoice</th><th scope="col">Customer</th><th scope="col">Destination</th><th scope="col">Departs</th><th scope="col">Agent</th></tr></thead>
                            <tbody class="stagger-rows">
                                @foreach ($reminders as $booking)
                                    <tr>
                                        <td><a class="table-link" href="{{ route('sales.bookings.show', $booking) }}">{{ $booking->invoice_no }}</a></td>
                                        <td>{{ $booking->customer_name }}</td>
                                        <td>{{ $booking->destination }}</td>
                                        <td><x-badge status="warning" class="pulse-soft">{{ fmt_date($booking->departure_date) }}</x-badge></td>
                                        <td>{{ $booking->creator?->name }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="glass-card regions-card" data-anim="fade-up" data-anim-delay="2">
                <div class="card-heading">
                    <h2>Top Destinations</h2>
                    <span class="muted">Last 90 days</span>
                </div>
                <div class="route-map">
                    <x-scenes.route-map :routes="array_map(fn ($name) => \Illuminate\Support\Str::before($name, ','), array_column($destinations, 'destination'))" />
                </div>
                @if ($destinations === [])
                    <p class="muted">Destinations appear once bookings are added.</p>
                @else
                    <ol class="destination-list">
                        @foreach ($destinations as $row)
                            <li><span>{{ $loop->iteration }}. {{ $row['destination'] }}</span><strong>{{ $row['count'] }} {{ \Illuminate\Support\Str::plural('booking', $row['count']) }}</strong></li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    @else
        {{-- Users without the sales widgets still get the greeting and the hero scene. --}}
        <section class="glass-card" data-anim="fade-up">
            <div class="live-greeting">
                <x-icon :name="$isNight ? 'moon' : 'sun'" @class(['greeting-icon', 'is-night' => $isNight]) data-anim="float" />
                <div>
                    <strong>{{ $greeting }}, {{ \Illuminate\Support\Str::before($user->name, ' ') }}</strong>
                    <span class="muted">Use the menu on the left to open the areas your role can see.</span>
                </div>
            </div>
            <div class="hero-scene"><x-scenes.hero :night="$isNight" /></div>
        </section>
    @endif

    {{-- Counts of users, roles, departments, designations (NAV-05) --}}
    @if ($counts !== [])
        <div class="count-grid" data-anim-stagger>
            @foreach ($counts as $tile)
                <x-stat-card :label="$tile['label']" :value="$tile['value']" :icon="$tile['icon']" :href="$tile['url']" tone="primary" />
            @endforeach
        </div>
    @endif
</div>
@endsection
