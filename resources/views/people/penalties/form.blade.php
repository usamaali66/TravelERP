@extends('layouts.app')
@section('title', $penalty->exists ? 'Edit penalty' : 'Add penalty')

@section('content')
    <x-page-header :title="$penalty->exists ? 'Edit penalty' : 'Add penalty'" :crumbs="['Restrictions and fines' => route('people.penalties.index'), ($penalty->exists ? 'Edit' : 'New') => null]" />

    <x-card subtitle="Agent penalties are deducted on that month's salary slip. A company penalty is a fee charged against the company on a booking and never touches salary.">
        <form method="POST" action="{{ $penalty->exists ? route('people.penalties.update', $penalty->id) : route('people.penalties.store') }}" enctype="multipart/form-data" class="c-form" id="penalty-form">
            @csrf
            @if ($penalty->exists) @method('PUT') @endif
            <div class="c-form-grid">
                <div class="c-field span-full">
                    <span>Applies to<b class="required-star">*</b></span>
                    <div class="choice-row">
                        @foreach ($companyAllowed ? \App\Enums\PenaltyTarget::cases() : [\App\Enums\PenaltyTarget::Agent] as $target)
                            <label class="choice-pill"><input type="radio" name="applies_to" value="{{ $target->value }}" @checked(old('applies_to', $penalty->applies_to?->value) === $target->value) data-toggle-target="#agent-fields" data-toggle-value="agent"><span>{{ $target->label() }}</span></label>
                        @endforeach
                    </div>
                </div>
                <div id="agent-fields" class="span-full c-form-grid">
                    <x-form.select name="user_id" label="Agent" :options="$agents->all()" :value="$penalty->user_id" :required="true" />
                </div>
                <label class="c-field">
                    <span>Rule</span>
                    <select name="rule_id" data-rule>
                        <option value="">No rule</option>
                        @foreach ($rules as $rule)
                            <option value="{{ $rule->id }}" data-amount="{{ $rule->default_amount }}" data-currency="{{ $rule->currency }}" @selected((string) old('rule_id', $penalty->rule_id) === (string) $rule->id)>{{ $rule->name }} ({{ $rule->applies_to->label() }})</option>
                        @endforeach
                    </select>
                </label>
                <x-form.date name="penalty_date" label="Date" :value="$penalty->penalty_date" :required="true" />
                <x-form.money name="amount" label="Amount" :value="$penalty->amount" :required="true" hint="Filled from the rule; you can change it." />
                <x-form.select name="currency" label="Currency" :options="array_combine($currencies, $currencies)" :value="$penalty->currency" :required="true" :placeholder="false" />
                @if ($companyAllowed)
                    <x-form.select name="booking_id" label="Booking" :options="$bookings->all()" :value="$penalty->booking_id" placeholder="No booking" hint="Required for a company penalty." />
                    <x-form.input name="charged_by" label="Charged by" :value="$penalty->charged_by" hint="For a company penalty: who charged the fee (airline, supplier ...)." />
                @endif
                <x-form.textarea name="reason" label="Reason" :value="$penalty->reason" :rows="3" />
                <x-form.file name="evidence" label="Evidence" />
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('people.penalties.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">{{ $penalty->exists ? 'Save' : 'Add penalty' }}</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection

@push('scripts')
    <script>
        (function () {
            var form = document.getElementById('penalty-form');
            var rule = form.querySelector('[data-rule]');
            rule.addEventListener('change', function () {
                var option = rule.options[rule.selectedIndex];
                if (option.getAttribute('data-amount')) {
                    form.querySelector('[name=amount]').value = parseFloat(option.getAttribute('data-amount')).toFixed(2);
                    form.querySelector('[name=currency]').value = option.getAttribute('data-currency');
                }
            });
        })();
    </script>
@endpush
