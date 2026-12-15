@extends('layouts.app')
@section('title', 'Inquiries')

@section('content')
    <x-page-header title="Inquiries" :crumbs="['Inquiries' => null]">
        @perm('inquiry', 'create')
            <x-button icon="plus" :href="route('sales.inquiries.create')">Add inquiry</x-button>
        @endperm
    </x-page-header>

    <nav class="button-strip" aria-label="Inquiry lists">
        @foreach ($filters as $key => $label)
            <a @class(['secondary-button', 'is-active' => $filter === $key]) href="{{ route('sales.inquiries.index', ['filter' => $key]) }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <x-card :flush="true" class="c-resource">
        <x-filters placeholder="Client, mobile, e-mail, route or notes…" :reset="route('sales.inquiries.index', ['filter' => $filter])">
            @if ($agents->isNotEmpty())
                <label class="c-filter"><span>Agent</span>
                    <select name="agent"><option value="">All agents</option>
                        @foreach ($agents as $id => $name)<option value="{{ $id }}" @selected((string) request('agent') === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                </label>
            @endif
            <label class="c-filter"><span>Stage</span>
                <select name="status"><option value="">All stages</option>
                    @foreach (\App\Enums\InquiryStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select>
            </label>
            <label class="c-filter"><span>From</span><input type="date" name="from" value="{{ request('from') }}"></label>
            <label class="c-filter"><span>To</span><input type="date" name="to" value="{{ request('to') }}"></label>
        </x-filters>

        <x-table :rows="$rows" empty="No inquiries here" emptyText="Add an inquiry, or wait for one from the website." minWidth="1120" class="dense-table inquiry-table">
            <x-slot:head>
                <x-th>Date</x-th><x-th>Client name</x-th><x-th>Mobile number</x-th><x-th>Departure</x-th><x-th>Destination</x-th><x-th>Departure date</x-th><x-th>Return date</x-th><x-th>Passengers</x-th><x-th>Assigned to</x-th><x-th>Stage</x-th><x-th><span class="sr-only">Actions</span></x-th>
            </x-slot:head>
            @foreach ($rows as $inquiry)
                <tr @class(['row-new' => $inquiry->created_at->gt(now()->subMinutes(30))])>
                    <td class="nowrap muted">{{ fmt_date($inquiry->inquiry_date) }}</td>
                    <td>
                        <a class="table-link" href="{{ route('sales.inquiries.show', $inquiry->id) }}">{{ $inquiry->name }}</a>@if ($inquiry->email)<small class="c-cell-note">{{ $inquiry->email }}</small>@endif
                        @if ($note = $inquiry->latestNote)
                            <small class="c-cell-note is-note" title="{{ $note->body }}"><x-icon name="note" /> {{ $note->author?->name ?? 'Website' }}, {{ fmt_date($note->created_at) }}: {{ str($note->body)->limit(40) }}</small>
                        @else
                            <small class="c-cell-note is-empty"><x-icon name="note" /> No notes yet</small>
                        @endif
                    </td>
                    <td class="nowrap">{{ $inquiry->phone ?: '—' }}</td>
                    <td>{{ $inquiry->departure ?: '—' }}</td>
                    <td>{{ $inquiry->destination ?: '—' }}</td>
                    <td class="nowrap">{{ fmt_date($inquiry->departure_date) }}</td>
                    <td class="nowrap">{{ fmt_date($inquiry->return_date) }}</td>
                    <td class="num">{{ $inquiry->passengers_count ?? '—' }}</td>
                    <td>{{ $inquiry->assignee?->name ?? 'Unassigned' }}</td>
                    <td><x-badge :status="$inquiry->status->badge()">{{ $inquiry->status->label() }}</x-badge></td>
                    <td><div class="c-row-actions">
                        <a class="secondary-button" href="{{ route('sales.inquiries.show', $inquiry->id) }}">View</a>
                        @perm('inquiry', 'edit')<a class="secondary-button" href="{{ route('sales.inquiries.edit', $inquiry->id) }}">{{ $inquiry->assigned_to ? 'Edit' : 'Assign' }}</a>@endperm
                        @if ($inquiry->status->isOpen() && auth()->user()->canDo('booking', 'create'))
                            <a class="secondary-button" href="{{ route('sales.bookings.create', ['inquiry' => $inquiry->id]) }}">Book</a>
                        @endif
                    </div></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
