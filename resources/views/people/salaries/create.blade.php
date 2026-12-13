@extends('layouts.app')
@section('title', 'Generate salary slip')

@section('content')
    <x-page-header title="Generate salary slip" :crumbs="['Salary slips' => route('people.salaries.index'), 'Generate' => null]" />

    <x-card>
        <form method="GET" action="{{ route('people.salaries.create') }}" class="c-toolbar" data-no-guard>
            <label class="c-filter"><span>Employee</span>
                <select name="user" required><option value="">Choose…</option>
                    @foreach ($people as $id => $name)<option value="{{ $id }}" @selected($person?->id === $id)>{{ $name }}</option>@endforeach
                </select>
            </label>
            <label class="c-filter"><span>Month</span><input type="month" name="month" value="{{ $month }}" required></label>
            <x-button type="submit" variant="secondary" icon="refresh">Load</x-button>
        </form>
    </x-card>

    @if ($person && $preview)
        @if ($exists)
            <div class="alert alert-warning mt"><x-icon name="info" /><span>A slip for {{ $person->name }} for this month already exists. <a class="text-link" href="{{ route('people.salaries.show', $exists->id) }}">Open it</a>, or delete it to generate it again.</span></div>
        @endif
        @if (blank($person->legal_name))
            <div class="alert alert-info mt"><x-icon name="info" /><span>The slip prints the name <strong>{{ $person->name }}</strong>.@perm('user', 'edit') <a class="text-link" href="{{ route('people.users.edit', $person->id) }}">Add the original name</a> to print that instead.@endperm</span></div>
        @endif
        @foreach ($preview['warnings'] as $warning)
            <div class="alert alert-warning mt"><x-icon name="alert" /><span>{{ $warning }}</span></div>
        @endforeach

        <form method="POST" action="{{ route('people.salaries.preview') }}" class="grid-side mt" id="slip-form">
            @csrf
            <input type="hidden" name="user_id" value="{{ $person->id }}">
            <input type="hidden" name="month" value="{{ $month }}">

            <x-card title="Inputs" subtitle="Change a value and press Preview to recalculate. Commission is always typed by the admin.">
                <div class="c-form-grid cols-3">
                    <x-form.input name="working_days" type="number" label="Working days" :value="$typed['working_days'] ?? $preview['inputs']['working_days']" min="1" max="31" />
                    <x-form.input name="unpaid_days" type="number" label="Unpaid (absent) days" :value="$typed['unpaid_days'] ?? 0" min="0" max="31" />
                    <x-form.input name="half_days" type="number" label="Half days" :value="$typed['half_days'] ?? 0" min="0" max="31" />
                    <x-form.input name="lates" type="number" label="Late arrivals" :value="$preview['inputs']['lates']" min="0"
                        :hint="$preview['late_fine_amount'] !== null
                            ? 'Counted from attendance. Each late is fined '.money($preview['late_fine_amount'], 'PKR', 0).' (see Fines below); no day is deducted.'
                            : 'Counted from attendance. '.setting('lates_per_day', 3).' lates = 1 day.'" />
                    <x-form.money name="commission" label="Commission" currency="PKR" :value="$typed['commission'] ?? 0" />
                    <x-form.money name="other_bonus" label="Other bonus" currency="PKR" :value="$typed['other_bonus'] ?? 0" />
                    <x-form.input name="holiday_payout_days" type="number" step="0.5" label="Holiday days to pay out" :value="$typed['holiday_payout_days'] ?? 0" min="0" :hint="'Remaining: '.($preview['allowance']?->remaining_days ?? 0)" />
                    <x-form.money name="security_payback" label="Security to pay back" currency="PKR" :value="$typed['security_payback'] ?? 0" :hint="'Balance: '.money($preview['deposit']->balance, 'PKR', 0)" />
                    <div class="span-full stack" style="gap:8px">
                        <div @class(['alert', 'alert-success' => $preview['bonus_reached'], 'alert-info' => ! $preview['bonus_reached']]) id="bonus-line">
                            <x-icon :name="$preview['bonus_reached'] ? 'star' : 'info'" />
                            <span>Total profit this month: <strong>{{ money($preview['profit']) }}</strong>. Reached {{ money($preview['threshold']) }} profit: <strong>{{ $preview['bonus_reached'] ? 'Yes' : 'No' }}</strong>.</span>
                        </div>
                        <x-form.checkbox name="add_profit_bonus" :label="'Add profit bonus ('.money(setting('profit_bonus_amount_pkr', 10000), 'PKR', 0).')'" :checked="(bool) ($typed['add_profit_bonus'] ?? false)" :switch="true" :disabled="! $preview['bonus_reached']" hint="Manual: tick it every month the person reaches the threshold." />
                        <x-form.checkbox name="include_penalties" :label="'Deduct fines and penalties ('.$preview['penalties']->count().')'" :checked="(bool) ($typed['include_penalties'] ?? true)" :switch="true" />
                    </div>
                </div>
                <div class="c-form-footer">
                    <span>Daily rate {{ money($preview['daily_rate'], 'PKR', 2) }}</span>
                    <div class="row">
                        <x-button type="submit" variant="secondary" icon="refresh">Preview</x-button>
                        @perm('salary', 'create')
                            @unless ($exists)
                                <button type="submit" class="primary-button" formaction="{{ route('people.salaries.store') }}"><span class="btn-label"><x-icon name="check" /><span>Save slip</span></span></button>
                            @endunless
                        @endperm
                    </div>
                </div>
            </x-card>

            @include('people.salaries.slip', ['lines' => $preview['lines'], 'totalIn' => $preview['total_in'], 'totalOut' => $preview['total_out'], 'net' => $preview['net'], 'netGbp' => $preview['net_gbp'], 'title' => 'Preview · '.$person->name])
        </form>

        <x-card class="mt" title="Fines this month" id="slip-fines"
            :subtitle="$preview['penalties']->isEmpty()
                ? 'No fines for '.$person->name.' this month.'
                : 'Fines: '.money($preview['fines_total'], 'PKR', 0).' · Relief: '.money($preview['fine_relief_total'], 'PKR', 0).' · Charged: '.money(\App\Support\Money::sub($preview['fines_total'], $preview['fine_relief_total']), 'PKR', 0).'. Give relief here; press Preview to update the slip.'"
            :flush="$preview['penalties']->isNotEmpty()">
            @if ($preview['penalties']->isNotEmpty())
                <div class="table-scroll c-table-scroll">
                    <table class="c-table">
                        <thead><tr><th>Date</th><th>Rule / reason</th><th class="num">Fine</th><th class="num">Relief</th><th class="num">Charged</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($preview['penalties'] as $penalty)
                                <tr>
                                    <td class="nowrap">{{ fmt_date($penalty->penalty_date) }}</td>
                                    <td>{{ $penalty->rule?->name ?? '—' }}<small class="c-cell-note">{{ $penalty->reason }}</small></td>
                                    <td class="num">{{ money($penalty->amount, $penalty->currency, 0) }}</td>
                                    <td class="num">
                                        @if ($penalty->hasRelief())
                                            <span class="text-success">−{{ money($penalty->relief_amount, $penalty->currency, 0) }}</span><small class="c-cell-note" title="{{ $penalty->relief_reason }}">{{ str($penalty->relief_reason)->limit(40) }}</small>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="num"><strong>{{ money($penalty->netAmount(), $penalty->currency, 0) }}</strong></td>
                                    <td><x-badge :status="$penalty->status->badge()">{{ $penalty->status->label() }}</x-badge></td>
                                    <td>
                                        @perm('restriction', 'update')
                                            <a class="secondary-button btn-sm" href="{{ route('people.penalties.relief', ['id' => $penalty->id, 'back' => route('people.salaries.create', ['user' => $person->id, 'month' => $month]).'#slip-fines']) }}">{{ $penalty->hasRelief() ? 'Change relief' : 'Relief' }}</a>
                                        @endperm
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            var line = document.getElementById('bonus-line');
            if (line && line.classList.contains('alert-success')) { YF.anim.sparkle(line); }
        })();
    </script>
@endpush
