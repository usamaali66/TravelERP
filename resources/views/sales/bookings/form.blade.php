@extends('layouts.app')
@section('title', $booking->exists ? 'Edit '.$booking->invoice_no : 'New booking')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/vendor/quill/quill.snow.css') }}">
@endpush

@section('content')
    <x-page-header :title="$booking->exists ? 'Edit '.$booking->invoice_no : 'New booking'"
        :crumbs="['Bookings' => route('sales.bookings.index'), ($booking->exists ? $booking->invoice_no : 'New') => null]">
        @if ($booking->exists && $booking->duplicated_from_id)
            <x-badge status="info">Duplicated from {{ $booking->duplicatedFrom?->invoice_no }}</x-badge>
        @endif
    </x-page-header>

    @if ($booking->exists)
        @include('sales.bookings.actions', ['booking' => $booking, 'assignable' => collect()])
    @endif

    @if ($booking->exists && $booking->isLocked())
        <div class="alert alert-warning mb"><x-icon name="lock" /><span>This booking is {{ $booking->stage->label() }}. Only the Creator can change the core details.</span></div>
    @endif

    <form method="POST" action="{{ $booking->exists ? route('sales.bookings.update', $booking->id) : route('sales.bookings.store') }}"
        enctype="multipart/form-data" class="c-form booking-form" id="booking-form" style="margin-top:0"
        data-rates='@json($rates)' data-method-source='@json($methodSource)' data-suggest-url="{{ route('sales.customers.suggest') }}"
        data-received="{{ $booking->exists ? $booking->received_total : 0 }}" data-creating="{{ $booking->exists ? '0' : '1' }}">
        @csrf
        @if ($booking->exists)
            @method('PUT')
        @endif
        <input type="hidden" name="customer_id" id="customer_id" value="{{ old('customer_id', $booking->customer_id) }}">

        <div class="grid-side booking-layout">
            <div class="stack">
                {{-- Part 1: customer and flight --}}
                <x-card title="Customer" subtitle="Typing a name, phone or e-mail suggests returning customers.">
                    <div class="c-form-grid cols-3">
                        <label @class(['c-field', 'has-error' => $errors->has('supplier_id')]) for="f-supplier_id">
                            <span>Supplier<b class="required-star">*</b></span>
                            <select id="f-supplier_id" name="supplier_id" required data-supplier>
                                <option value="">Choose…</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" data-currency="{{ $supplier->billing_currency }}" @selected((string) old('supplier_id', $booking->supplier_id) === (string) $supplier->id)>{{ $supplier->name }} ({{ $supplier->billing_currency }})</option>
                                @endforeach
                            </select>
                            <span class="c-form-error">@error('supplier_id'){{ $message }}@enderror</span>
                        </label>
                        <x-form.select name="title" label="Title" :options="$titles" :value="$booking->title" :required="true" />
                        <div class="suggest-wrap">
                            <x-form.input name="customer_name" label="Customer name" :value="$booking->customer_name" :required="true" autocomplete="off" data-suggest />
                            <div class="suggest-list" role="listbox" hidden></div>
                        </div>
                        <x-form.input name="phone" label="Phone" :value="$booking->phone" :required="true" autocomplete="off" data-suggest placeholder="+44 7700 900123" />
                        <x-form.input name="email" type="email" label="E-mail" :value="$booking->email" :required="true" autocomplete="off" data-suggest hint="Receipts and reminders go here." />
                        <x-form.input name="post_code" label="Post code" :value="$booking->post_code" />
                        @if ($assignable->isNotEmpty())
                            <x-form.select name="agent_id" label="Agent" :options="$assignable->all() + [$booking->created_by => $booking->creator?->name]" :value="$booking->created_by" :placeholder="false" hint="Choose another agent to assign the file to them." />
                        @endif
                    </div>
                    <div class="alert alert-info mt" id="customer-picked" @if (! old('customer_id', $booking->customer_id)) hidden @endif>
                        <x-icon name="users" /><span>Returning customer linked. <button type="button" class="text-link" id="customer-unlink">Unlink</button></span>
                    </div>
                </x-card>

                <x-card title="Flight">
                    <div class="route-preview" aria-hidden="true">
                        <span data-route-from>{{ $booking->departure_airport ?: 'From' }}</span>
                        <svg viewBox="0 0 200 30" preserveAspectRatio="none"><path d="M4 22 Q100 -6 196 22" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="4 6" data-route-line/></svg>
                        <span class="route-plane"><x-icon name="plane" /></span>
                        <span data-route-to>{{ $booking->destination ?: 'To' }}</span>
                    </div>
                    <div class="c-form-grid cols-3">
                        <x-form.select name="airline_id" label="Airline" :options="$airlines->all()" :value="$booking->airline_id" :required="true" />
                        <x-form.input name="departure_airport" label="From" :value="$booking->departure_airport" :required="true" data-route="from" placeholder="LHR" />
                        <x-form.input name="destination" label="To" :value="$booking->destination" :required="true" data-route="to" placeholder="ISB" />
                        <div class="c-field">
                            <span>Flight type<b class="required-star">*</b></span>
                            <div class="choice-row">
                                @foreach ($flightTypes as $key => $label)
                                    <label class="choice-pill">
                                        <input type="radio" name="flight_type" value="{{ $key }}" @checked(old('flight_type', $booking->flight_type) === $key) data-toggle-target="#return-field" data-toggle-value="round" required>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <span class="c-form-error">@error('flight_type'){{ $message }}@enderror</span>
                        </div>
                        <x-form.date name="departure_date" label="Departure date" :value="$booking->departure_date" :required="true" />
                        <div id="return-field"><x-form.date name="return_date" label="Return date" :value="$booking->return_date" :required="true" /></div>
                        <x-form.input name="pnr" label="PNR" :value="$booking->pnr" :required="true" maxlength="40" />
                        <x-form.input name="vendor_locator" label="Vendor locator" :value="$booking->vendor_locator" maxlength="60" />
                        <x-form.input name="baggage" label="Baggage" :value="$booking->baggage" maxlength="120" placeholder="2 x 23kg + 7kg hand" hint="Printed on the customer's invoice." />
                        <x-form.select name="booking_class" label="Class" :options="$classes" :value="$booking->booking_class" :required="true" />
                        <x-form.select name="stopover_type" label="Stopover" :options="['direct' => 'Direct', 'with_stop' => 'With stop']" :value="$booking->stopover_type" :required="true" :placeholder="false" data-toggle-target="#stop-field" data-toggle-value="with_stop" />
                        <div id="stop-field" class="span-2"><x-form.input name="stopover_detail" label="Stop details" :value="$booking->stopover_detail" :required="true" placeholder="Doha, 3h 20m" /></div>
                        @if ($inquiries->isNotEmpty())
                            <x-form.select name="inquiry_id" label="Converted from inquiry" :options="$inquiries->all()" :value="$booking->inquiry_id" placeholder="Not from an inquiry" />
                        @endif
                    </div>
                </x-card>

                {{-- Part 2: passenger blocks --}}
                <x-card title="Passengers">
                    <x-slot:actions>
                        <label class="c-field passenger-count">
                            <span>Passengers<b class="required-star">*</b></span>
                            <input type="number" name="passengers_count" id="passengers_count" min="1" max="20" value="{{ old('passengers_count', count($passengers)) }}" required>
                        </label>
                    </x-slot:actions>
                    @error('passengers_count')<div class="alert alert-danger mb"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
                    <div id="passenger-list" class="stack">
                        @foreach ($passengers as $i => $passenger)
                            @include('sales.bookings.passenger', ['i' => $i, 'passenger' => $passenger, 'titles' => $titles])
                        @endforeach
                    </div>
                    <template id="passenger-template">
                        @include('sales.bookings.passenger', ['i' => '__INDEX__', 'passenger' => [], 'titles' => $titles])
                    </template>
                </x-card>

                {{-- Part 4: Flight Details (rich text) --}}
                <x-card title="Flight Details" subtitle="The itinerary the customer sees.">
                    <div class="c-field span-full {{ $errors->has('flight_details') ? 'has-error' : '' }}">
                        <div id="flight-details-editor" class="rich-editor" @if ($booking->exists && auth()->user()->canDo('document', 'create')) data-image-url="{{ route('sales.documents.flight-image', $booking->id) }}" @endif>{!! old('flight_details', $booking->flight_details) !!}</div>
                        <textarea name="flight_details" id="flight_details" hidden>{{ old('flight_details', $booking->flight_details) }}</textarea>
                        <span class="c-form-error">@error('flight_details'){{ $message }}@enderror</span>
                    </div>
                </x-card>

                {{-- Part 5: Airline Segments (one plain textarea, directly under Flight Details) --}}
                <x-card title="Airline Segments" subtitle="Paste or type all segments: airline, flight numbers, from, to, dates and times, baggage.">
                    <x-form.textarea name="airline_segments" label="Segments" :value="$booking->airline_segments" :rows="8" class="mono" />
                </x-card>

                {{-- Part 6: payment --}}
                <x-card title="Payment" subtitle="The portal only records where the money came from. No payment provider is contacted.">
                    <div class="c-form-grid cols-3">
                        <x-form.select name="payment_method" label="Payment method" :options="$methods" :value="$booking->payment_method" :required="true" data-method />
                        @if (! $booking->exists)
                            <x-form.select name="payment_source" label="Payment source" :options="$sources" :value="null" :required="true" data-source hint="Where the money came from." />
                        @endif
                        <div class="c-field">
                            <span>Payment type<b class="required-star">*</b></span>
                            <div class="choice-row">
                                @foreach (\App\Enums\PaymentType::cases() as $type)
                                    <label class="choice-pill">
                                        <input type="radio" name="payment_type" value="{{ $type->value }}" @checked(old('payment_type', $booking->payment_type?->value ?? 'partial') === $type->value) data-toggle-target="#due-field" data-toggle-value="partial" data-payment-type required>
                                        <span>{{ $type->label() }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <span class="c-form-error">@error('payment_type'){{ $message }}@enderror</span>
                        </div>
                        @if (! $booking->exists)
                            <x-form.money name="received_now" label="Received now" currency="GBP" :value="old('received_now', 0)" :required="true" data-money="received" />
                            <x-form.input name="payment_reference" label="Reference" hint="Teya / PayPal transaction id" maxlength="120" />
                        @else
                            <div class="c-field"><span>Received so far</span><strong class="odometer">{{ money($booking->received_total) }}</strong><small class="c-field-hint">Add or change payments on the booking's Payments tab.</small></div>
                        @endif
                        <div id="due-field"><x-form.date name="due_date" label="Due date" :value="$booking->due_date" :required="true" /></div>
                    </div>
                </x-card>

                {{-- Part 7: documents --}}
                @perm('document', 'create')
                    <x-card title="Documents" subtitle="Passport pictures, visas, e-tickets, receipts and supplier invoices.">
                        <div class="c-form-grid">
                            <x-form.file name="passports" label="Passport pictures" :multiple="true" />
                            <div class="stack" style="gap:10px">
                                <x-form.file name="documents" label="Other documents" :multiple="true" />
                                <x-form.select name="documents_category" label="Category of the other documents" :options="collect($categories)->except('passport')->all()" :value="'other'" :placeholder="false" />
                            </div>
                        </div>
                    </x-card>
                @endperm
            </div>

            {{-- Part 3: the money box (live preview; the server recomputes on save) --}}
            <aside class="glass-card money-box" data-anim="slide-left">
                <h2>Money box</h2>
                <p class="card-sub">Live preview. The server recalculates everything on save.</p>

                <div class="c-form-grid" style="grid-template-columns: 1fr 110px; margin-top: 14px">
                    <x-form.money name="supplier_cost_amount" label="Supplier cost" :value="$booking->supplier_cost_amount" :required="true" data-money="cost" />
                    <x-form.select name="supplier_cost_currency" label="Currency" :options="array_combine($currencies, $currencies)" :value="$booking->supplier_cost_currency ?: 'GBP'" :required="true" :placeholder="false" data-cost-currency />
                </div>
                <p class="muted rate-line" data-rate-line></p>

                @if ($isCreator)
                    <details class="override" @if (old('exchange_rate_override', $booking->exchange_rate_overridden ? $booking->exchange_rate_used : null)) open @endif>
                        <summary class="text-link">Override the exchange rate (Creator)</summary>
                        <div class="c-form-grid" style="grid-template-columns: 1fr; margin-top: 10px">
                            <x-form.input name="exchange_rate_override" type="number" label="Rate (1 unit = GBP)" step="0.00000001" :value="$booking->exchange_rate_overridden ? $booking->exchange_rate_used : null" data-rate-override />
                            <x-form.input name="exchange_rate_override_reason" label="Reason" :value="$booking->exchange_rate_override_reason" />
                        </div>
                    </details>
                @endif

                <dl class="money-lines">
                    <div><dt>Sale price</dt><dd class="odometer" data-out="sale">GBP 0.00</dd></div>
                    <div><dt>Supplier cost (GBP)</dt><dd class="odometer" data-out="cost">GBP 0.00</dd></div>
                    <div><dt>Card charges</dt><dd class="odometer" data-out="card">GBP 0.00</dd></div>
                    <div class="is-total"><dt>Profit</dt><dd class="odometer" data-out="profit">GBP 0.00</dd></div>
                    <div><dt>Received</dt><dd class="odometer" data-out="received">GBP 0.00</dd></div>
                    <div class="is-total"><dt>Remaining</dt><dd class="odometer" data-out="remaining">GBP 0.00</dd></div>
                </dl>

                <div class="money-actions">
                    <x-button variant="secondary" :href="$booking->exists ? route('sales.bookings.show', $booking->id) : route('sales.bookings.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">{{ $booking->exists ? 'Save booking' : 'Save booking' }}</x-button>
                </div>
            </aside>
        </div>
    </form>
@endsection

@push('scripts')
    <script src="{{ asset('assets/vendor/quill/quill.js') }}"></script>
    <script src="{{ asset_v('assets/app/booking-form.js') }}"></script>
@endpush
