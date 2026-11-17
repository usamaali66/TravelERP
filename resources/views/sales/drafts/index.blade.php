@extends('layouts.app')
@section('title', 'Booking drafts')

@section('content')
    <x-page-header title="Booking drafts" :crumbs="['Booking drafts' => null]">
        @perm('draft_type', 'view')
            <x-button variant="secondary" icon="layers" :href="route('sales.draft-types.index')">Draft types</x-button>
        @endperm
    </x-page-header>

    <div class="alert alert-info mb"><x-icon name="info" /><span>Create a draft from a booking's <strong>Drafts</strong> tab. All drafts of all bookings are listed here.</span></div>

    <x-card :flush="true" class="c-resource">
        <x-filters placeholder="Draft no, invoice or customer…" :reset="route('sales.drafts.index')">
            <label class="c-filter"><span>Type</span>
                <select name="type"><option value="">All types</option>
                    @foreach ($types as $id => $name)<option value="{{ $id }}" @selected((string) request('type') === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </label>
            <label class="c-filter"><span>Status</span>
                <select name="status"><option value="">All statuses</option>
                    @foreach (\App\Enums\DraftStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select>
            </label>
            @if ($agents->isNotEmpty())
                <label class="c-filter"><span>Agent</span>
                    <select name="agent"><option value="">All agents</option>
                        @foreach ($agents as $id => $name)<option value="{{ $id }}" @selected((string) request('agent') === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                </label>
            @endif
            <label class="c-filter"><span>From</span><input type="date" name="from" value="{{ request('from') }}"></label>
            <label class="c-filter"><span>To</span><input type="date" name="to" value="{{ request('to') }}"></label>
        </x-filters>

        <x-table :rows="$rows" empty="No drafts yet" emptyText="Date-change and e-ticket drafts created from bookings appear here." minWidth="900">
            <x-slot:head>
                <x-th sort="draft_no">Draft</x-th><x-th>Type</x-th><x-th>Booking</x-th><x-th>Customer</x-th><x-th>Agent</x-th>
                <x-th sort="status">Status</x-th><x-th sort="updated_at">Last change</x-th><x-th><span class="sr-only">Actions</span></x-th>
            </x-slot:head>
            @foreach ($rows as $draft)
                <tr>
                    <td><a class="table-link" href="{{ route('sales.drafts.show', $draft->id) }}">{{ $draft->draft_no }}</a></td>
                    <td>{{ $draft->type?->name }}</td>
                    <td>{{ $draft->booking?->invoice_no }}</td>
                    <td>{{ $draft->booking?->customer_name }}</td>
                    <td>{{ $draft->creator?->name }}</td>
                    <td><x-badge :status="$draft->status->badge()" class="chip-step">{{ $draft->status->label() }}</x-badge></td>
                    <td class="muted">{{ fmt_datetime($draft->updated_at) }}</td>
                    <td><div class="c-row-actions">
                        <a class="secondary-button" href="{{ route('sales.drafts.show', $draft->id) }}">View</a>
                        <a class="secondary-button" href="{{ route('sales.drafts.print', $draft->id) }}" data-no-bar>PDF</a>
                    </div></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
