@extends('layouts.app')
@section('title', 'Restrictions and fines')

@section('content')
    <x-page-header title="Restrictions and fines" :crumbs="['Restrictions and fines' => null]">
        @perm('restriction', 'view')
            <x-button variant="secondary" icon="list" :href="route('people.restrictions.index')">Rules</x-button>
        @endperm
        @perm('restriction', 'create')
            @if ($companyAllowed)
                <x-button variant="secondary" icon="building" :href="route('people.penalties.create', ['applies_to' => 'company'])">Company penalty</x-button>
            @endif
            <x-button icon="plus" :href="route('people.penalties.create')">Agent penalty</x-button>
        @endperm
    </x-page-header>

    <x-card :flush="true" class="c-resource">
        <x-filters :search="false" :reset="route('people.penalties.index')">
            <label class="c-filter"><span>Applies to</span>
                <select name="applies_to"><option value="">Agents and company</option><option value="agent" @selected(request('applies_to') === 'agent')>Agents</option><option value="company" @selected(request('applies_to') === 'company')>Company</option></select>
            </label>
            <label class="c-filter"><span>Status</span>
                <select name="status"><option value="">All</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="relieved" @selected(request('status') === 'relieved')>Relieved</option><option value="cancelled" @selected(request('status') === 'cancelled')>Cancelled</option></select>
            </label>
            @if ($people->isNotEmpty())
                <label class="c-filter"><span>Agent</span>
                    <select name="person"><option value="">Everyone</option>
                        @foreach ($people as $id => $name)<option value="{{ $id }}" @selected((string) request('person') === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                </label>
            @endif
        </x-filters>

        <x-table :rows="$rows" empty="No penalties" emptyText="Penalties for agents and fees charged to the company appear here." minWidth="980">
            <x-slot:head><x-th>Date</x-th><x-th>Applies to</x-th><x-th>Rule / reason</x-th><x-th numeric>Amount</x-th><x-th>Booking</x-th><x-th>Salary</x-th><x-th>Status</x-th><x-th><span class="sr-only">Actions</span></x-th></x-slot:head>
            @foreach ($rows as $penalty)
                <tr @class(['row-red-edge' => session('penalty_added') === $penalty->id])>
                    <td class="nowrap">{{ fmt_date($penalty->penalty_date) }}</td>
                    <td>{{ $penalty->applies_to->label() }}@if ($penalty->user)<small class="c-cell-note">{{ $penalty->user->name }}</small>@endif</td>
                    <td>{{ $penalty->rule?->name ?? '—' }}<small class="c-cell-note">{{ $penalty->reason }}</small></td>
                    <td class="num">
                        <strong>{{ money($penalty->amount, $penalty->currency, $penalty->currency === 'PKR' ? 0 : 2) }}</strong>
                        @if ($penalty->hasRelief())
                            <small class="c-cell-note text-success" title="{{ $penalty->relief_reason }}">Relief −{{ money($penalty->relief_amount, $penalty->currency, $penalty->currency === 'PKR' ? 0 : 2) }}</small>
                        @endif
                    </td>
                    <td>{{ $penalty->booking?->invoice_no ?? '—' }}@if ($penalty->charged_by)<small class="c-cell-note">by {{ $penalty->charged_by }}</small>@endif</td>
                    <td>{{ $penalty->salary ? $penalty->salary->periodLabel() : ($penalty->applies_to === \App\Enums\PenaltyTarget::Agent ? 'Next slip' : '—') }}</td>
                    <td><x-badge :status="$penalty->status->badge()">{{ $penalty->status->label() }}</x-badge>@if ($penalty->hasRelief())<small class="c-cell-note" title="{{ $penalty->relief_reason }}">by {{ $penalty->relievedBy?->name ?? '—' }}</small>@endif</td>
                    <td><div class="c-row-actions">
                        @foreach ($penalty->documents as $document)
                            <a class="secondary-button" href="{{ route('sales.documents.preview', $document->id) }}" target="_blank" rel="noopener" data-no-bar>Evidence</a>
                        @endforeach
                        @if ($penalty->applies_to === \App\Enums\PenaltyTarget::Agent && $penalty->status !== \App\Enums\PenaltyStatus::Cancelled && ! $penalty->taken_in_salary_id)
                            @perm('restriction', 'update')
                                <a class="secondary-button" href="{{ route('people.penalties.relief', $penalty->id) }}">{{ $penalty->hasRelief() ? 'Change relief' : 'Relief' }}</a>
                            @endperm
                        @endif
                        @if ($penalty->status === \App\Enums\PenaltyStatus::Active && ! $penalty->taken_in_salary_id)
                            @perm('restriction', 'update')
                                <form method="POST" action="{{ route('people.penalties.cancel', $penalty->id) }}">@csrf<button class="secondary-button" type="submit">Cancel</button></form>
                            @endperm
                            @perm('restriction', 'edit')<a class="secondary-button" href="{{ route('people.penalties.edit', $penalty->id) }}">Edit</a>@endperm
                        @endif
                        @perm('restriction', 'delete')<a class="secondary-button is-danger" href="{{ route('people.penalties.delete', $penalty->id) }}">Delete</a>@endperm
                    </div></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
