@extends('layouts.app')
@section('title', 'Weekly ticket costs')

@php($weekUrl = fn ($date) => route('finance.ledger.weekly', ['week' => $date->toDateString()]))

@section('content')
    <x-page-header title="Weekly ticket costs" :crumbs="['Supplier ledger' => route('finance.ledger.index'), 'Weekly ticket costs' => null]">
        @perm('supplier_ledger', 'create')
            <x-button icon="plus" :href="route('finance.ledger-costs.create', ['week' => $monday->toDateString()])">Add ticket cost</x-button>
        @endperm
    </x-page-header>

    <nav class="button-strip" aria-label="Week">
        <a class="secondary-button" href="{{ $weekUrl($monday->copy()->subWeek()) }}">&larr; Week before</a>
        <span class="week-label">{{ fmt_date($from ?? $monday) }} – {{ fmt_date($to ?? $monday->copy()->addDays(6)) }}</span>
        <a class="secondary-button" href="{{ $weekUrl($monday->copy()->addWeek()) }}">Week after &rarr;</a>
        @unless (! $from && $monday->isSameDay($thisWeek))
            <a class="secondary-button" href="{{ $weekUrl($thisWeek) }}">This week</a>
        @endunless
    </nav>

    <x-card :flush="true" class="c-resource mb">
        @include('finance.ledger.date-filter', ['from' => $from, 'to' => $to, 'keep' => ['week' => $monday->toDateString()], 'clearUrl' => $weekUrl($monday)])
    </x-card>

    <div class="order-summary-grid" data-anim-stagger>
        <x-stat-card :label="$from ? 'Tickets '.fmt_date($from).' – '.fmt_date($to) : 'Tickets this week'" :value="$total" :decimals="2" prefix="GBP " icon="ledger" />
        <x-stat-card :label="$from ? 'Still to pay in these dates' : 'Still to pay this week'" :value="$unpaid" :decimals="2" prefix="GBP " icon="alert" tone="danger" />
        <x-stat-card label="Unpaid from earlier weeks" :value="$before['total']" :decimals="2" prefix="GBP " icon="coins" tone="warning"
            :href="$before['oldest'] ? $weekUrl($before['oldest']) : null"
            :hint="$before['count'] > 0 ? $before['count'].' '.str('ticket')->plural($before['count']).' · open the oldest week' : 'Nothing open'" />
    </div>

    @error('items')
        <div class="alert alert-danger mb" role="alert"><x-icon name="alert" /><span>{{ $message }}</span></div>
    @enderror

    @forelse ($rows as $row)
        @php($supplier = $row['supplier'])
        @php($open = $row['items']->whereNull('payment'))
        <x-card :flush="true" class="c-resource mb" :title="$supplier->name"
            :subtitle="$open->isEmpty() ? 'Everything here is paid.' : 'To pay: '.collect($row['due'])->map(fn ($amount, $currency) => money($amount, $currency))->implode(' + ')">
            <x-slot:actions>
                <x-badge :status="$open->isEmpty() ? 'green' : 'amber'">{{ $open->isEmpty() ? 'Paid' : $open->count().' to pay' }}</x-badge>
                <a class="secondary-button" href="{{ route('finance.ledger.statement', $supplier->id) }}">Statement</a>
            </x-slot:actions>
            <form method="POST" action="{{ route('finance.ledger.weekly-pay') }}" data-week-pay>
                @csrf
                <input type="hidden" name="supplier_id" value="{{ $supplier->id }}">
                <input type="hidden" name="week" value="{{ $monday->toDateString() }}">
                <input type="hidden" name="from" value="{{ $from }}">
                <input type="hidden" name="to" value="{{ $to }}">
                {{-- Stops the Enter key in "Reference" from paying the first row. --}}
                <button type="submit" disabled hidden aria-hidden="true"></button>
                <div class="table-scroll c-table-scroll">
                    <table class="c-table" style="min-width: 820px">
                        <thead><tr><th><span class="sr-only">Pay</span></th><th>Date</th><th>Ticket</th><th>Details</th><th class="num">Cost</th><th class="num">GBP</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($row['items'] as $item)
                                <tr>
                                    <td>
                                        @if ($item['payment'] === null)
                                            @perm('supplier_ledger', 'create')
                                                <input type="checkbox" name="{{ $item['key'] }}[]" value="{{ $item['id'] }}" checked aria-label="Pay {{ $item['reference'] }}" data-amount="{{ $item['amount'] }}" data-currency="{{ $item['currency'] }}">
                                            @endperm
                                        @endif
                                    </td>
                                    <td class="nowrap">{{ fmt_date($item['date']) }}</td>
                                    <td>
                                        @if ($item['key'] === 'bookings')
                                            <a class="table-link" href="{{ route('sales.bookings.show', $item['id']) }}">{{ $item['reference'] }}</a>
                                        @else
                                            <strong>{{ $item['reference'] }}</strong><small class="c-cell-note">Added by hand</small>
                                        @endif
                                    </td>
                                    <td class="muted">{{ $item['description'] ?: '—' }}</td>
                                    <td class="num">{{ money($item['amount'], $item['currency']) }}</td>
                                    <td class="num muted">{{ money($item['amount_gbp']) }}</td>
                                    <td><x-badge :status="$item['payment'] ? 'green' : 'amber'">{{ $item['payment'] ? 'Paid '.fmt_date($item['payment']->paid_on) : 'To pay' }}</x-badge></td>
                                    <td><div class="c-row-actions">
                                        @if ($item['payment'] === null)
                                            @perm('supplier_ledger', 'create')
                                                <button type="submit" class="secondary-button" name="only" value="{{ $item['key'] }}:{{ $item['id'] }}" aria-label="Mark {{ $item['reference'] }} as paid">Mark as paid</button>
                                            @endperm
                                        @endif
                                        @if ($item['payment'])
                                            @perm('supplier_ledger', 'edit')
                                                <a class="secondary-button" href="{{ route('finance.ledger-payments.edit', $item['payment']->id) }}">Payment</a>
                                            @endperm
                                        @elseif ($item['key'] === 'costs')
                                            @perm('supplier_ledger', 'edit')
                                                <a class="secondary-button" href="{{ route('finance.ledger-costs.edit', $item['id']) }}">Edit</a>
                                            @endperm
                                            @perm('supplier_ledger', 'delete')
                                                <a class="secondary-button is-danger" href="{{ route('finance.ledger-costs.delete', $item['id']) }}">Delete</a>
                                            @endperm
                                        @endif
                                    </div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($open->isNotEmpty())
                    @perm('supplier_ledger', 'create')
                        <div class="c-toolbar week-pay">
                            <label class="c-filter"><span>Paid on</span><input type="date" name="paid_on" value="{{ company_today()->toDateString() }}" required></label>
                            <label class="c-filter"><span>Method</span>
                                <select name="method"><option value="">Not specified</option>
                                    @foreach ($methods as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                                </select>
                            </label>
                            <label class="c-filter"><span>Reference</span><input type="text" name="reference" maxlength="120" placeholder="Bank reference"></label>
                            <x-button type="submit" icon="check">Mark ticked as paid</x-button>
                            <strong data-week-total aria-live="polite"></strong>
                        </div>
                    @endperm
                @endif
            </form>
        </x-card>
    @empty
        <x-card>
            <x-empty-state title="No tickets this week" text="Bookings appear here when they move to Issued. Use Add ticket cost for a ticket that is not on a booking." />
        </x-card>
    @endforelse
@endsection

@push('scripts')
    <script>
        // The amount of the ticked tickets, per currency, next to "Mark as paid".
        document.querySelectorAll('form[data-week-pay]').forEach(function (form) {
            var label = form.querySelector('[data-week-total]');
            if (!label) { return; }
            function update() {
                var sums = {};
                form.querySelectorAll('[data-amount]:checked').forEach(function (box) {
                    sums[box.dataset.currency] = (sums[box.dataset.currency] || 0) + Math.round(parseFloat(box.dataset.amount) * 100);
                });
                var text = Object.keys(sums).map(function (currency) {
                    return currency + ' ' + (sums[currency] / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }).join(' + ');
                label.textContent = text || 'Nothing chosen';
                form.querySelector('.week-pay [type="submit"]').disabled = text === '';
            }
            form.addEventListener('change', update);
            update();
        });
    </script>
@endpush
