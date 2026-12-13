@extends('layouts.app')
@section('title', 'Bookings · '.$lists[$list])

@section('content')
    <x-page-header :title="'Bookings · '.$lists[$list]" :crumbs="['Bookings' => route('sales.bookings.index'), $lists[$list] => null]">
        <x-button variant="secondary" icon="download" :href="route('sales.bookings.export', request()->query())" data-no-bar>Export CSV</x-button>
        @perm('booking', 'create')
            <x-button icon="plus" :href="route('sales.bookings.create')">New booking</x-button>
        @endperm
    </x-page-header>

    {{-- Booking actions are visible buttons, never hidden in a dropdown. --}}
    <nav class="button-strip" aria-label="Booking lists">
        @perm('booking', 'create')
            <a class="secondary-button" href="{{ route('sales.bookings.create') }}"><x-icon name="plus" /> New</a>
        @endperm
        @foreach ($lists as $key => $label)
            <a @class(['secondary-button', 'is-active' => $list === $key]) href="{{ route('sales.bookings.index', ['list' => $key]) }}" @if ($list === $key) aria-current="page" @endif>
                {{ $key === 'new' ? 'New files' : $label }}
                @if ($key === 'reminder')
                    <span class="count-badge pulse-soft" data-reminder-count data-pulse @if ($counts['reminder'] < 1) hidden @endif>{{ $counts['reminder'] }}</span>
                @elseif (isset($counts[$key]))
                    <span class="tab-count">{{ $counts[$key] }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    @if ($followUps !== null || $target !== null)
        <div class="grid-2 mb">
            @if ($followUps !== null && Route::has('sales.followups.index'))
                <section class="glass-card" data-anim="fade-up">
                    <div class="card-heading"><h2>Follow-up status</h2></div>
                    @include('partials.followup-tags', ['counts' => $followUps, 'active' => null])
                </section>
            @endif
            @if ($target !== null)
                @include('partials.target-strip', ['target' => $target])
            @endif
        </div>
    @endif

    <x-card :flush="true" class="c-resource">
        {{-- The search boxes follow the order of the table columns; everything else is under More filters. --}}
        @php($more = collect(['supplier', 'airline', 'stage', 'payment_type', 'source', 'from', 'to'])->contains(fn ($key) => request()->filled($key)))
        <x-filters placeholder="Phone, PNR, e-ticket, segments…" :reset="route('sales.bookings.index', ['list' => $list])" class="booking-filters">
            <label class="c-filter"><span>Invoice</span><input type="text" name="invoice" value="{{ request('invoice') }}" placeholder="YFHL…" size="9"></label>
            <label class="c-filter"><span>Customer</span><input type="text" name="customer" value="{{ request('customer') }}" placeholder="Name, phone, e-mail" size="16"></label>
            @if ($agents->isNotEmpty())
                <label class="c-filter"><span>Agent</span>
                    <select name="agent"><option value="">All agents</option>
                        @foreach ($agents as $id => $name)<option value="{{ $id }}" @selected((string) request('agent') === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                </label>
            @endif
            @foreach (['created_at' => 'Booking Date', 'issued_at' => 'Issued Date'] as $key => $label)
                <div class="c-filter" role="group" aria-label="{{ $label }}"><span>{{ $label }}</span>
                    <span class="c-range">
                        <input type="date" name="{{ $key }}_from" value="{{ request($key.'_from') }}" aria-label="{{ $label }} from">
                        <input type="date" name="{{ $key }}_to" value="{{ request($key.'_to') }}" aria-label="{{ $label }} to">
                    </span>
                </div>
            @endforeach
            <label class="c-filter"><span>Remaining</span>
                <select name="remaining"><option value="">Any amount</option>
                    <option value="due" @selected(request('remaining') === 'due')>Still to pay</option>
                    <option value="paid" @selected(request('remaining') === 'paid')>Fully paid</option>
                </select>
            </label>
            {{-- <div class="c-filter" role="group" aria-label="Issued date"><span>Issued date</span>
                <span class="c-range">
                    <input type="date" name="issued_from" value="{{ request('issued_from') }}" aria-label="Issued date from">
                    <input type="date" name="issued_to" value="{{ request('issued_to') }}" aria-label="Issued date to">
                </span>
            </div> --}}
            <details class="more-filters" @if ($more) open @endif>
                <summary class="secondary-button"><x-icon name="filter" /> More filters</summary>
                <div class="more-filters-body">
                    <label class="c-filter"><span>Supplier</span>
                        <select name="supplier"><option value="">All suppliers</option>
                            @foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected((string) request('supplier') === (string) $id)>{{ $name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="c-filter"><span>Airline</span>
                        <select name="airline"><option value="">All airlines</option>
                            @foreach ($airlines as $id => $name)<option value="{{ $id }}" @selected((string) request('airline') === (string) $id)>{{ $name }}</option>@endforeach
                        </select>
                    </label>
                    @if ($list === 'view')
                        <label class="c-filter"><span>Stage</span>
                            <select name="stage"><option value="">All stages</option>
                                @foreach (\App\Enums\BookingStage::cases() as $stage)<option value="{{ $stage->value }}" @selected(request('stage') === $stage->value)>{{ $stage->label() }}</option>@endforeach
                            </select>
                        </label>
                    @endif
                    <label class="c-filter"><span>Payment type</span>
                        <select name="payment_type"><option value="">Full and partial</option>
                            <option value="full" @selected(request('payment_type') === 'full')>Full</option>
                            <option value="partial" @selected(request('payment_type') === 'partial')>Partial</option>
                        </select>
                    </label>
                    <label class="c-filter"><span>Payment source</span>
                        <select name="source"><option value="">All sources</option>
                            @foreach (\App\Support\Lookup::options('payment_sources') as $key => $label)<option value="{{ $key }}" @selected(request('source') === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </label>
                    <div class="c-filter" role="group" aria-label="Booking date"><span>Booking date</span>
                        <span class="c-range">
                            <input type="date" name="from" value="{{ request('from') }}" aria-label="Booking date from">
                            <input type="date" name="to" value="{{ request('to') }}" aria-label="Booking date to">
                        </span>
                    </div>
                </div>
            </details>
            @if (request('today'))<input type="hidden" name="today" value="1">@endif
            @if (request('overdue'))<input type="hidden" name="overdue" value="1">@endif
        </x-filters>

        @if (request('today') || request('overdue'))
            <div class="alert alert-info" style="margin: 12px 14px 0">
                <x-icon name="filter" />
                <span>Showing {{ request('today') ? "today's bookings" : 'overdue payments only' }}. <a class="text-link" href="{{ route('sales.bookings.index', ['list' => $list]) }}">Show all</a></span>
            </div>
        @endif

        <x-table :rows="$rows" empty="No bookings here" emptyText="Bookings that match this list and filters appear here." minWidth="1040" class="dense-table booking-table">
            <x-slot:head>
                <x-th sort="invoice_seq">Invoice</x-th>
                <x-th sort="customer_name">Customer</x-th>
                <x-th sort="agent">Agent</x-th>
                <x-th sort="departure_date">Departure</x-th>
                <x-th sort="return_date">Return</x-th>
                <x-th sort="sale_price" numeric>Sale</x-th>
                <x-th sort="profit" numeric>Profit</x-th>
                <x-th sort="received_total" numeric>Received</x-th>
                <x-th sort="remaining" numeric>Remaining</x-th>
                <x-th sort="due_date">Due date</x-th>
                <x-th><span class="sr-only">Actions</span></x-th>
            </x-slot:head>
            @foreach ($rows as $booking)
                @php($overdue = $booking->isOverdue())
                <tr @class(['row-overdue' => $overdue, 'row-new' => session('booking_saved') === $booking->invoice_no]) data-booking="{{ $booking->id }}">
                    <td><a class="table-link" href="{{ route('sales.bookings.show', $booking->id) }}">{{ $booking->invoice_no }}</a>@if (in_array($list, ['view', 'reminder'], true))<small class="c-cell-note">{{ $booking->stage->label() }}</small>@endif</td>
                    <td>
                        {{ $booking->customer_name }}<small class="c-cell-note">{{ $booking->phone }}</small>
                        @if ($note = $booking->latestNote)
                            <small class="c-cell-note is-note" title="{{ $note->body }}"><x-icon name="note" /> {{ $note->author?->name }}, {{ fmt_date($note->created_at) }}: {{ str($note->body)->limit(40) }}</small>
                        @else
                            <small class="c-cell-note is-empty"><x-icon name="note" /> No notes yet</small>
                        @endif
                    </td>
                    <td>{{ $booking->creator?->name ?? '—' }}</td>
                    <td class="nowrap">{{ fmt_date($booking->departure_date) }}</td>
                    <td class="nowrap">{{ fmt_date($booking->return_date) }}</td>
                    <td class="num">{{ money($booking->sale_price) }}</td>
                    <td class="num">{{ money($booking->profit) }}</td>
                    <td class="num">{{ money($booking->received_total) }}</td>
                    <td class="num"><strong @class(['text-danger' => $overdue])>{{ money($booking->remaining) }}</strong></td>
                    <td class="nowrap">
                        @if ($booking->due_date)
                            <x-badge :status="$overdue ? 'danger' : 'neutral'" @class(['pulse-soft' => $overdue])>{{ fmt_date($booking->due_date) }}</x-badge>@if ($overdue)<small class="c-cell-note text-danger">Overdue</small>@endif
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        <div class="c-row-actions">
                            @can('edit', $booking)
                                <a class="secondary-button" href="{{ route('sales.bookings.edit', $booking->id) }}">Edit</a>
                            @endcan
                            <a class="secondary-button" href="{{ route('sales.bookings.invoice', $booking->id) }}" target="_blank" rel="noopener">Invoice</a>
                            <a class="secondary-button" href="{{ route('sales.bookings.show', $booking->id) }}#tab-payments">Payments</a>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
