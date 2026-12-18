@extends('layouts.app')
@section('title', 'Bank reconciliation')

@section('content')
    <x-page-header title="Bank reconciliation" :crumbs="['Bank reconciliation' => null]">
        <x-button variant="secondary" icon="chart" :href="route('finance.reconciliation.report')">Report</x-button>
        <x-button variant="secondary" icon="bank" :href="route('finance.bank-accounts.index')">Accounts</x-button>
        @perm('bank_reconciliation', 'create')
            <x-button variant="secondary" icon="wallet" :href="route('finance.bank-withdrawals.create', ['account' => $account?->id])">Withdraw money</x-button>
            @perm('supplier_ledger', 'create')
                <x-button variant="secondary" icon="coins" :href="route('finance.bank-supplier-payments.create', ['account' => $account?->id])">Supplier Payments</x-button>
            @endperm
            <x-button variant="secondary" icon="plus" :href="route('finance.bank-lines.create', ['account' => $account?->id])">Manual line</x-button>
            <x-button icon="upload" :href="route('finance.bank-imports.create', ['account' => $account?->id])">Import CSV</x-button>
        @endperm
    </x-page-header>

    @if ($accounts->isEmpty())
        <x-card>
            <x-empty-state title="No bank accounts yet" text="Add the bank account your customers pay into, then import its statement.">
                @perm('bank_reconciliation', 'create')<x-button icon="plus" :href="route('finance.bank-accounts.create')">Add bank account</x-button>@endperm
            </x-empty-state>
        </x-card>
    @else
        <nav class="button-strip" aria-label="Accounts">
            @foreach ($accounts as $item)
                <a @class(['secondary-button', 'is-active' => $account?->id === $item->id]) href="{{ route('finance.reconciliation.index', ['account' => $item->id]) }}">{{ $item->label() }}</a>
            @endforeach
        </nav>

        {{-- What each bank holds: opening balance + money in − money out (statement lines and withdrawals). --}}
        <div class="order-summary-grid mb" data-anim-stagger id="bank-balances">
            @foreach ($accounts as $item)
                <x-stat-card :label="$item->label()" :value="$item->balance()" :decimals="2" :prefix="$item->currency.' '" icon="bank" :tone="(float) $item->balance() < 0 ? 'danger' : 'success'"
                    :href="route('finance.reconciliation.index', ['account' => $item->id])"
                    :hint="'In '.money($item->money_in ?? 0, $item->currency).' · out '.money(abs((float) ($item->money_out ?? 0)), $item->currency)" />
            @endforeach
            @if ($accounts->count() > 1)
                @foreach ($totals as $currency => $amount)
                    <x-stat-card :label="'Total in all banks ('.$currency.')'" :value="$amount" :decimals="2" :prefix="$currency.' '" icon="coins" />
                @endforeach
            @endif
        </div>

        <div class="order-summary-grid" data-anim-stagger>
            <x-stat-card label="Unmatched statement lines" :value="$counts['unmatched_lines']" icon="scale" tone="warning" />
            <x-stat-card label="Unmatched receipts" :value="$counts['unmatched_receipts']" icon="receipt" tone="danger" />
            <x-stat-card label="Matched lines" :value="$counts['matched']" icon="check" tone="success" />
            <x-stat-card label="Disputed" :value="$counts['disputed']" icon="alert" tone="danger" />
        </div>

        @if ($withdrawals->isNotEmpty())
            <x-card class="mb" title="Withdrawals and supplier payments" :subtitle="$account->label().' · balance '.money($account->balance(), $account->currency).' (opening '.money($account->opening_balance, $account->currency).')'" :flush="true" id="withdrawals">
                <x-table :rows="$withdrawals" empty="No withdrawals typed yet" minWidth="560">
                    <x-slot:head><x-th>Date</x-th><x-th numeric>Amount</x-th><x-th>What it was for</x-th><x-th>Reference</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
                    @foreach ($withdrawals as $line)
                        <tr>
                            <td class="nowrap">{{ fmt_date($line->line_date) }}</td>
                            <td class="num">{{ money(abs((float) $line->amount), $account->currency) }}</td>
                            <td>{{ $line->description }}</td>
                            <td>{{ $line->reference ?: '—' }}</td>
                            <td>@perm('bank_reconciliation', 'delete')<a class="secondary-button btn-sm is-danger" href="{{ route('finance.bank-lines.delete', $line->id) }}">Remove</a>@endperm</td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        @endif

        <x-card title="Statement credits to match" subtitle="Suggestions come from the date window (±{{ setting('reconcile_date_window_days', 3) }} days), the amount (card fees up to {{ setting('reconcile_fee_tolerance_percent', 3) }}%) and the invoice number or name in the description. Nothing is matched until you confirm it.">
            @forelse ($unmatched as $item)
                @php($line = $item['line'])
                <article @class(['recon-row', 'pulse-soft' => $item['suggestions']->isEmpty()])>
                    <div class="recon-line">
                        <strong>{{ money($line->amount, $line->account?->currency ?? 'GBP') }}</strong>
                        <span>{{ fmt_date($line->line_date) }}</span>
                        <small class="muted">{{ $line->description }} {{ $line->reference }}</small>
                    </div>
                    <div class="recon-suggestions">
                        @forelse ($item['suggestions'] as $suggestion)
                            @php($payment = $suggestion['payment'])
                            <form method="POST" action="{{ route('finance.bank-lines.match', $line->id) }}" class="recon-suggestion" data-snap>
                                @csrf
                                <input type="hidden" name="payments[]" value="{{ $payment->id }}">
                                <span>
                                    <strong>{{ $payment->booking?->invoice_no }}</strong> · {{ $payment->booking?->customer_name }}
                                    · {{ money($payment->amount, $payment->currency) }} · {{ fmt_date($payment->paid_at) }} · {{ lookup_label('payment_methods', $payment->method) }}
                                    <small class="muted">{{ implode(' · ', $suggestion['reasons']) }}</small>
                                </span>
                                <x-badge status="info">Score {{ $suggestion['score'] }}</x-badge>
                                @perm('bank_reconciliation', 'update')<button type="submit" class="secondary-button btn-sm">Confirm match</button>@endperm
                            </form>
                        @empty
                            <p class="muted">No matching payment found. This money has no booking yet, or the payment was not recorded.</p>
                        @endforelse
                    </div>
                    @perm('bank_reconciliation', 'update')
                        <form method="POST" action="{{ route('finance.bank-lines.dispute', $line->id) }}" class="row recon-dispute">
                            @csrf
                            <input type="text" name="note" placeholder="Why is this disputed?" aria-label="Dispute note" class="perm-scope" required>
                            <button type="submit" class="secondary-button btn-sm is-danger">Dispute</button>
                            <a class="text-link" href="{{ route('finance.bank-lines.delete', $line->id) }}">Remove line</a>
                        </form>
                    @endperm
                </article>
            @empty
                <x-empty-state title="Nothing to match" text="Every credit on this account is matched. Import the next statement when it arrives." />
            @endforelse
        </x-card>

        <div class="grid-2 mt">
            <x-card title="Unmatched receipts" subtitle="The portal says paid, but no statement line is matched yet." :flush="true">
                <x-table :rows="$receipts" empty="All receipts matched" minWidth="480">
                    <x-slot:head><x-th>Date</x-th><x-th>Booking</x-th><x-th numeric>GBP</x-th><x-th>Method</x-th></x-slot:head>
                    @foreach ($receipts as $payment)
                        <tr class="pulse-soft" id="receipt-{{ $payment->id }}"><td>{{ fmt_date($payment->paid_at) }}</td><td>{{ $payment->booking?->invoice_no }}</td><td class="num">{{ money($payment->amount_gbp) }}</td><td>{{ lookup_label('payment_methods', $payment->method) }}</td></tr>
                    @endforeach
                </x-table>
            </x-card>
            <x-card title="Recently matched" :flush="true">
                <x-table :rows="$matched" empty="Nothing matched yet" minWidth="480">
                    <x-slot:head><x-th>Line</x-th><x-th>Payments</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
                    @foreach ($matched as $line)
                        <tr @class(['row-green' => session('matched_line') === $line->id])>
                            <td>{{ fmt_date($line->line_date) }} · {{ money($line->amount, $account->currency) }}</td>
                            <td>{{ $line->payments->map(fn ($p) => $p->booking?->invoice_no)->implode(', ') }}</td>
                            <td>@perm('bank_reconciliation', 'update')<form method="POST" action="{{ route('finance.bank-lines.unmatch', $line->id) }}">@csrf<button type="submit" class="secondary-button btn-sm">Unmatch</button></form>@endperm</td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        </div>

        @if ($disputed->isNotEmpty() || $imports->isNotEmpty())
            <div class="grid-2 mt">
                <x-card title="Disputed lines" :flush="true">
                    <x-table :rows="$disputed" empty="No disputes" minWidth="420">
                        <x-slot:head><x-th>Line</x-th><x-th>Note</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
                        @foreach ($disputed as $line)
                            <tr><td>{{ fmt_date($line->line_date) }} · {{ money($line->amount, $account->currency) }}</td><td>{{ $line->dispute_note }}</td>
                                <td>@perm('bank_reconciliation', 'update')<form method="POST" action="{{ route('finance.bank-lines.unmatch', $line->id) }}">@csrf<button type="submit" class="secondary-button btn-sm">Reopen</button></form>@endperm</td></tr>
                        @endforeach
                    </x-table>
                </x-card>
                <x-card title="Imports" :flush="true">
                    <x-table :rows="$imports" empty="No imports" minWidth="420">
                        <x-slot:head><x-th>File</x-th><x-th>Rows</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
                        @foreach ($imports as $import)
                            <tr><td>{{ $import->original_name }}<small class="c-cell-note">{{ fmt_datetime($import->created_at) }}</small></td><td>{{ $import->rows_imported }} imported · {{ $import->rows_skipped }} skipped</td>
                                <td>@perm('bank_reconciliation', 'delete')<a class="secondary-button btn-sm is-danger" href="{{ route('finance.bank-imports.delete', $import->id) }}">Remove</a>@endperm</td></tr>
                        @endforeach
                    </x-table>
                </x-card>
            </div>
        @endif
    @endif
@endsection

@push('scripts')
    <script>
        /* Confirming a suggestion: the line and the payment slide together and snap, then the page refreshes. */
        document.querySelectorAll('form[data-snap]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (form.dataset.snapped || YF.anim.isOff()) { return; }
                e.preventDefault();
                form.dataset.snapped = '1';
                YF.anim.restart(form, 'snap-together');
                YF.anim.restart(form.closest('.recon-row'), 'row-green');
                setTimeout(function () { form.submit(); }, 420);
            });
        });
    </script>
@endpush
