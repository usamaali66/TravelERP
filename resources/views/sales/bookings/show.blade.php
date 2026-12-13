@extends('layouts.app')
@section('title', $booking->invoice_no)

@section('content')
    <x-page-header :title="$booking->invoice_no" :crumbs="['Bookings' => route('sales.bookings.index'), $booking->invoice_no => null]">
        @if ($canEditCore)
            @perm('booking', 'edit')
                <x-button variant="secondary" icon="edit" :href="route('sales.bookings.edit', $booking->id)">Edit</x-button>
            @endperm
        @endif
    </x-page-header>

    @include('sales.bookings.actions')

    @if ($booking->duplicated_from_id || $booking->duplicates->isNotEmpty())
        <div class="alert alert-info mb">
            <x-icon name="copy" />
            <span>
                @if ($booking->duplicatedFrom)
                    Duplicated from <a class="text-link" href="{{ route('sales.bookings.show', $booking->duplicated_from_id) }}">{{ $booking->duplicatedFrom->invoice_no }}</a>.
                @endif
                @foreach ($booking->duplicates as $copy)
                    {{ $copy->invoice_no }} was duplicated from this file.
                @endforeach
            </span>
        </div>
    @endif

    {{-- Boarding pass with the stage pipeline as a flight path with three gates --}}
    <section class="glass-card boarding-pass" data-anim="fade-up" id="boarding-pass">
        <div class="bp-main">
            <div class="bp-route">
                <div><small>From</small><strong>{{ $booking->departure_airport }}</strong><span>{{ fmt_date($booking->departure_date) }}</span></div>
                <div class="bp-line" aria-hidden="true">
                    <svg viewBox="0 0 200 40" preserveAspectRatio="none"><path data-draw d="M4 30 Q100 -8 196 30" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="5 6"/></svg>
                    <span class="bp-plane"><x-icon name="plane" /></span>
                </div>
                <div class="bp-to"><small>To</small><strong>{{ $booking->destination }}</strong><span>{{ $booking->return_date ? 'Back '.fmt_date($booking->return_date) : lookup_label('flight_types', $booking->flight_type) }}</span></div>
            </div>
            <dl class="bp-facts">
                <div><dt>Passenger(s)</dt><dd>{{ $booking->title ? lookup_label('titles', $booking->title).' ' : '' }}{{ $booking->customer_name }} @if ($booking->passengers_count > 1)+{{ $booking->passengers_count - 1 }}@endif</dd></div>
                <div><dt>Airline</dt><dd>{{ $booking->airline?->label() }}</dd></div>
                <div><dt>Class</dt><dd>{{ lookup_label('booking_classes', $booking->booking_class) }}</dd></div>
                <div><dt>PNR</dt><dd><strong>{{ $booking->pnr }}</strong></dd></div>
                <div><dt>Stopover</dt><dd>{{ $booking->stopover_type->label() }}{{ $booking->stopover_detail ? ' · '.$booking->stopover_detail : '' }}</dd></div>
                <div><dt>Agent</dt><dd>{{ $booking->creator?->name }}</dd></div>
            </dl>
        </div>
        <div class="bp-stub">
            <small>Invoice</small>
            <strong class="stamp-in">{{ $booking->invoice_no }}</strong>
            <x-badge :status="$booking->stage->badge()">{{ $booking->stage->label() }}</x-badge>
            <div class="bp-money">
                <span>Sale <b>{{ money($booking->sale_price) }}</b></span>
                <span>Remaining <b @class(['text-danger' => $booking->isOverdue()])>{{ money($booking->remaining) }}</b></span>
            </div>
        </div>
    </section>

    <section class="glass-card stage-path mt" data-anim="fade-up" data-anim-delay="1" aria-label="Booking stage">
        <ol class="gates" style="--progress: {{ $booking->stage->position() }}">
            @foreach (\App\Enums\BookingStage::cases() as $stage)
                <li @class(['gate', 'is-done' => $stage->position() < $booking->stage->position(), 'is-current' => $stage === $booking->stage])>
                    <span class="gate-dot">{{ $loop->iteration }}</span>
                    <span>{{ $stage->label() }}</span>
                </li>
            @endforeach
            <span class="gate-plane gate-plane-{{ $booking->stage->position() }}" aria-hidden="true"><x-icon name="plane" /></span>
        </ol>
        @perm('booking', 'edit')
        {{-- @php
        dd($booking->isLocked());
        @endphp --}}
        @if ($booking->isLocked() == false ) 
            <div class="row">
                @if ($prev = $booking->stage->previous())
                    <form method="POST" action="{{ route('sales.bookings.stage', $booking->id) }}" data-stage-form>
                        @csrf
                        <input type="hidden" name="stage" value="{{ $prev->value }}">
                        <x-button type="submit" variant="secondary" icon="undo">Move back to {{ $prev->label() }}</x-button>
                    </form>
                @endif
                @if ($booking->stage === \App\Enums\BookingStage::Clear)
                    <form method="POST" action="{{ route('sales.bookings.stage', $booking->id) }}" data-stage-form>
                        @csrf
                        <input type="hidden" name="stage" value="booking">
                        <x-button type="submit" variant="secondary" icon="undo">Move back to Booking</x-button>
                    </form>
                @endif
                @if ($next = $booking->stage->next())
                    <form method="POST" action="{{ route('sales.bookings.stage', $booking->id) }}" data-stage-form>
                        @csrf
                        <input type="hidden" name="stage" value="{{ $next->value }}">
                        <x-button type="submit" icon="arrow-right">Move to {{ $next->label() }}</x-button>
                    </form>
                @endif
            </div>
        @endif
            
        @endperm
    </section>

    {{-- The newest note, always visible under the booking (all notes are in the Notes tab). --}}
    @php($latestNote = $booking->notes->first())
    <section class="glass-card latest-note mt" data-anim="fade-up" data-anim-delay="2" id="latest-note" aria-label="Latest note">
        <span class="latest-note-icon" aria-hidden="true"><x-icon name="note" /></span>
        <div class="latest-note-body">
            @if ($latestNote)
                <div class="latest-note-head">
                    <strong>Latest note</strong>
                    <small>{{ $latestNote->author?->name ?? 'Unknown' }} · {{ fmt_datetime($latestNote->created_at) }}</small>
                </div>
                <p>{{ $latestNote->body }}</p>
            @else
                <div class="latest-note-head"><strong>Latest note</strong></div>
                <p class="muted">No notes yet.</p>
            @endif
        </div>
        <a class="secondary-button btn-sm" href="#tab-notes" data-open-tab="tab-notes">
            {{ $latestNote ? 'All notes ('.$booking->notes->count().')' : 'Add a note' }}
        </a>
    </section>

    <x-card class="mt" data-tabs-scope>
        <x-tabs :tabs="[
            'tab-overview' => 'Overview',
            'tab-passengers' => ['label' => 'Passengers', 'count' => $booking->passengers->count()],
            'tab-payments' => ['label' => 'Payments', 'count' => $booking->payments->count()],
            'tab-notes' => ['label' => 'Notes', 'count' => $booking->notes->count()],
            'tab-documents' => ['label' => 'Documents', 'count' => $booking->documents->count()],
            'tab-drafts' => ['label' => 'Drafts', 'count' => $drafts->count()],
            'tab-followups' => ['label' => 'Follow-ups', 'count' => $booking->followUps->count()],
            'tab-history' => 'History',
            'tab-customer' => ['label' => 'Customer history', 'count' => $customerHistory->count()],
        ]" />

        <section class="tab-panel" id="tab-overview" role="tabpanel">
            <div class="grid-2">
                <div>
                    <h3>Customer</h3>
                    <dl class="c-details">
                        <div><dt>Name</dt><dd>{{ lookup_label('titles', $booking->title) }} {{ $booking->customer_name }}</dd></div>
                        <div><dt>Phone</dt><dd>{{ $booking->phone }}</dd></div>
                        <div><dt>E-mail</dt><dd>{{ $booking->email }}</dd></div>
                        <div><dt>Post code</dt><dd>{{ $booking->post_code ?: '—' }}</dd></div>
                        <div><dt>Supplier</dt><dd>{{ $booking->supplier?->name }}</dd></div>
                        <div><dt>Vendor locator</dt><dd>{{ $booking->vendor_locator ?: '—' }}</dd></div>
                        <div><dt>Baggage</dt><dd>{{ $booking->baggage ?: '—' }}</dd></div>
                        @if ($booking->inquiry)
                            <div><dt>From inquiry</dt><dd>{{ $booking->inquiry->name }} · {{ fmt_date($booking->inquiry->inquiry_date) }}</dd></div>
                        @endif
                    </dl>
                </div>
                <div>
                    <h3>Money</h3>
                    <dl class="c-details">
                        <div><dt>Sale price</dt><dd><strong>{{ money($booking->sale_price) }}</strong></dd></div>
                        <div><dt>Supplier cost</dt><dd>{{ money($booking->supplier_cost_amount, $booking->supplier_cost_currency) }} @if ($booking->supplier_cost_currency !== 'GBP')<small class="muted">× {{ rtrim(rtrim((string) $booking->exchange_rate_used, '0'), '.') }} = {{ money($booking->supplier_cost_gbp) }}</small>@endif</dd></div>
                        <div><dt>Card charges</dt><dd>{{ money($booking->card_charges_total) }}</dd></div>
                        <div><dt>Profit</dt><dd><strong>{{ money($booking->profit) }}</strong></dd></div>
                        <div><dt>Payment</dt><dd>{{ $booking->payment_type?->label() }} · {{ lookup_label('payment_methods', $booking->payment_method) }}</dd></div>
                        <div><dt>Due date</dt><dd>{{ fmt_date($booking->due_date) }}</dd></div>
                    </dl>
                    @if ($booking->exchange_rate_overridden)
                        <div class="alert alert-warning"><x-icon name="exchange" /><span>Exchange rate overridden by the Creator: {{ $booking->exchange_rate_override_reason }}</span></div>
                    @endif
                </div>
            </div>
            <h3 class="mt">Flight Details</h3>
            <div class="rich-text">{!! $booking->flight_details ?: '<p class="muted">No flight details yet.</p>' !!}</div>
            <h3 class="mt">Airline Segments</h3>
            <pre class="segments">{{ $booking->airline_segments ?: 'No segments yet.' }}</pre>
        </section>

        <section class="tab-panel" id="tab-passengers" role="tabpanel" hidden>
            <div class="table-scroll">
                <table class="c-table" style="min-width: 900px">
                    <thead><tr><th>#</th><th>Name</th><th>Date of birth</th><th class="num">Fare</th><th class="num">Admin fees</th><th class="num">Taxes</th><th class="num">Total</th><th class="num">Card charges</th><th>E-ticket</th></tr></thead>
                    <tbody class="stagger-rows">
                        @foreach ($booking->passengers as $passenger)
                            <tr>
                                <td>{{ $passenger->position }}</td>
                                <td><strong>{{ lookup_label('titles', $passenger->title) }} {{ $passenger->fullName() }}</strong></td>
                                <td>{{ fmt_date($passenger->date_of_birth) }}</td>
                                <td class="num">{{ money($passenger->fare) }}</td>
                                <td class="num">{{ money($passenger->admin_fees) }}</td>
                                <td class="num">{{ money($passenger->additional_taxes) }}</td>
                                <td class="num"><strong>{{ money($passenger->total()) }}</strong></td>
                                <td class="num">{{ money($passenger->card_charges_deduction) }}</td>
                                <td>{{ $passenger->eticket_number ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="tab-panel" id="tab-payments" role="tabpanel" hidden>
            @perm('payment', 'create')
                <div class="row mb">
                    <x-button icon="plus" :href="route('sales.payments.create', $booking->id)">Add payment</x-button>
                    {{-- Hidden for now at the client's request; the page and e-mail still work. Remove this comment to show the button again.
                    <x-button variant="secondary" icon="send" :href="route('sales.payments.request', $booking->id)">Send payment request</x-button>
                    --}}
                </div>
            @endperm
            <div class="paid-share">
                <div class="row-between">
                    <span>Received <strong class="odometer" data-count-to="{{ $booking->received_total }}" data-decimals="2" data-prefix="GBP ">{{ money($booking->received_total) }}</strong> of {{ money($booking->sale_price) }}</span>
                    <span>Remaining <strong @class(['text-danger' => $booking->isOverdue()])>{{ money($booking->remaining) }}</strong></span>
                </div>
                <span class="progress-track"><span @class(['progress-fill', 'fill-green' => $paidShare >= 100]) style="width: {{ $paidShare }}%"></span></span>
            </div>
            @if ($booking->payments->isEmpty())
                <x-empty-state title="No payments yet" text="Record a payment once the money has arrived through PayPal, Teya or a bank transfer." />
            @else
                <div class="table-scroll">
                    <table class="c-table" style="min-width: 960px">
                        <thead><tr><th>Date</th><th class="num">Amount</th><th class="num">GBP</th><th>Method</th><th>Source</th><th>Reference</th><th>Received by</th><th>Bank</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody class="stagger-rows">
                            @foreach ($booking->payments as $payment)
                                <tr @class(['row-new' => session('payment_added') === $payment->id])>
                                    <td>{{ fmt_date($payment->paid_at) }}</td>
                                    <td class="num">{{ money($payment->amount, $payment->currency) }}</td>
                                    <td class="num">{{ money($payment->amount_gbp) }}</td>
                                    <td>{{ lookup_label('payment_methods', $payment->method) }}</td>
                                    <td><x-badge status="info">{{ lookup_label('payment_sources', $payment->source) }}</x-badge></td>
                                    <td class="muted">{{ $payment->reference ?: '—' }}</td>
                                    <td>{{ $payment->receiver?->name }}</td>
                                    <td><x-badge :status="$payment->isMatched() ? 'success' : 'neutral'">{{ $payment->isMatched() ? 'Matched' : 'Not matched' }}</x-badge></td>
                                    <td>
                                        <div class="c-row-actions">
                                            @php($receiptFile = $payment->documents->where('category', 'payment_receipt')->sortByDesc('id')->first())
                                            @if ($receiptFile)
                                                @perm('document', 'view')
                                                    @php($opensInBrowser = str_starts_with($receiptFile->mime, 'image/') || $receiptFile->mime === 'application/pdf')
                                                    <a class="secondary-button" href="{{ $opensInBrowser ? route('sales.documents.preview', $receiptFile->id) : route('sales.documents.show', $receiptFile->id) }}" @if ($opensInBrowser) target="_blank" rel="noopener" @endif data-no-bar title="{{ $receiptFile->original_name }}">Receipt</a>
                                                @endperm
                                            @endif
                                            @perm('payment', 'view')
                                                <a class="secondary-button" href="{{ route('sales.payments.receipt', $payment->id) }}" data-no-bar>PDF</a>
                                            @endperm
                                            @perm('payment', 'create')
                                                <form method="POST" action="{{ route('sales.payments.resend', $payment->id) }}">@csrf<button type="submit" class="secondary-button">Resend receipt</button></form>
                                            @endperm
                                            @perm('payment', 'edit')
                                                <a class="secondary-button" href="{{ route('sales.payments.edit', $payment->id) }}">Edit</a>
                                            @endperm
                                            @perm('payment', 'delete')
                                                <a class="secondary-button is-danger" href="{{ route('sales.payments.delete', $payment->id) }}">Delete</a>
                                            @endperm
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="tab-panel" id="tab-notes" role="tabpanel" hidden>
            <form method="POST" action="{{ route('sales.bookings.notes', $booking->id) }}" class="c-form" style="margin-top:0">
                @csrf
                <x-form.textarea name="body" label="Add a note" :rows="3" :required="true" />
                <div><x-button type="submit" icon="note">Add note</x-button></div>
            </form>
            <div class="timeline notes mt" data-anim-stagger>
                @forelse ($booking->notes as $note)
                    <article class="timeline-item">
                        <strong>{{ $note->author?->name ?? 'Unknown' }}</strong>
                        <small>{{ fmt_datetime($note->created_at) }}</small>
                        <p>{{ $note->body }}</p>
                    </article>
                @empty
                    <p class="muted">No notes yet.</p>
                @endforelse
            </div>
        </section>

        <section class="tab-panel" id="tab-documents" role="tabpanel" hidden>
            @includeIf('sales.documents.panel', ['owner' => $booking, 'documents' => $booking->documents])
        </section>

        <section class="tab-panel" id="tab-drafts" role="tabpanel" hidden>
            @includeIf('sales.drafts.panel', ['booking' => $booking, 'drafts' => $drafts, 'draftTypes' => $draftTypes])
        </section>

        <section class="tab-panel" id="tab-followups" role="tabpanel" hidden>
            @includeIf('sales.followups.panel', ['followUps' => $booking->followUps, 'booking' => $booking])
        </section>

        <section class="tab-panel" id="tab-history" role="tabpanel" hidden>
            <h3>Stage log</h3>
            <div class="timeline mb" data-anim-stagger>
                @foreach ($booking->stageLogs as $log)
                    <article class="timeline-item">
                        <strong>{{ $log->from_stage ? $log->from_stage->label().' → ' : 'Created in ' }}{{ $log->to_stage->label() }}</strong>
                        <small>{{ $log->user?->name ?? 'System' }} · {{ fmt_datetime($log->created_at) }}</small>
                    </article>
                @endforeach
            </div>
            <h3>Audit trail</h3>
            @include('partials.audit-timeline', ['entries' => $history, 'empty' => 'No changes recorded yet.'])
        </section>

        <section class="tab-panel" id="tab-customer" role="tabpanel" hidden>
            @include('sales.customers.history', ['history' => $customerHistory, 'canOpen' => $canOpen])
        </section>
    </x-card>
@endsection

@push('scripts')
    <script>
        (function () {
            /* Duplicate: a ghost copy of the boarding pass slides out, then the Edit form opens. */
            document.querySelectorAll('form[data-duplicate]').forEach(function (form) {
                form.addEventListener('submit', function (e) {
                    if (form.dataset.ghosted) { return; }
                    e.preventDefault();
                    form.dataset.ghosted = '1';
                    YF.anim.ghost(document.getElementById('boarding-pass'), function () { form.submit(); });
                });
            });
            /* Stage move: the plane flies to the next gate before the page reloads. */
            document.querySelectorAll('form[data-stage-form]').forEach(function (form) {
                form.addEventListener('submit', function (e) {
                    if (form.dataset.flown || YF.anim.isOff()) { return; }
                    e.preventDefault();
                    form.dataset.flown = '1';
                    var plane = document.querySelector('.gate-plane');
                    var target = { booking: 0, issued: 1, clear: 2 }[form.querySelector('[name=stage]').value];
                    if (plane) { plane.className = 'gate-plane gate-plane-' + target; }
                    setTimeout(function () { form.submit(); }, 420);
                });
            });
            @if ($errors->has('agent_id'))
                document.getElementById('assign-file')?.showModal();
            @endif
            @if (session('fully_paid'))
                YF.anim.confetti(document.querySelector('.paid-share'));
            @endif
        })();
    </script>
@endpush
