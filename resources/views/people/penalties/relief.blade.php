@extends('layouts.app')
@section('title', 'Fine relief')

@section('content')
    <x-page-header title="Fine relief" :crumbs="['Restrictions and fines' => route('people.penalties.index'), 'Relief' => null]" />

    <x-card subtitle="Waive all or part of this fine. A fine waived in full is saved as Relieved. The relief shows on the salary slip as “Fine relief”, added back to the salary.">
        <dl class="c-details mb">
            <div><dt>Agent</dt><dd>{{ $penalty->user?->name ?? 'Company' }}</dd></div>
            <div><dt>Date</dt><dd>{{ fmt_date($penalty->penalty_date) }}</dd></div>
            <div><dt>Rule / reason</dt><dd>{{ $penalty->rule?->name ?? '—' }}@if ($penalty->reason)<small class="c-cell-note">{{ $penalty->reason }}</small>@endif</dd></div>
            <div><dt>Fine</dt><dd><strong>{{ money($penalty->amount, $penalty->currency, 0) }}</strong></dd></div>
            @if ($penalty->hasRelief())
                <div><dt>Relief given</dt><dd>{{ money($penalty->relief_amount, $penalty->currency, 0) }} by {{ $penalty->relievedBy?->name ?? '—' }}, {{ fmt_datetime($penalty->relieved_at) }}<small class="c-cell-note">{{ $penalty->relief_reason }}</small></dd></div>
            @endif
        </dl>

        <form method="POST" action="{{ route('people.penalties.relief.save', $penalty->id) }}" class="c-form" id="relief-form">
            @csrf
            @method('PUT')
            <input type="hidden" name="back" value="{{ $back }}">
            <div class="c-form-grid">
                <x-form.money name="relief_amount" label="Relief" :currency="$penalty->currency" :value="old('relief_amount', $penalty->hasRelief() ? $penalty->relief_amount : $penalty->amount)" :required="true" :max="$penalty->amount"
                    :hint="'The full fine ('.money($penalty->amount, $penalty->currency, 0).') relieves it completely. 0 removes the relief.'" />
                <x-form.textarea name="relief_reason" label="Reason for relief" :value="old('relief_reason', $penalty->relief_reason)" :rows="2" :required="true" />
            </div>
            <div class="c-form-footer">
                <a class="secondary-button" href="{{ $back }}">Cancel</a>
                <x-button type="submit" icon="check">Save relief</x-button>
            </div>
        </form>
    </x-card>
@endsection
