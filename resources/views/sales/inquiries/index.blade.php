@extends('layouts.app')
@section('title', 'Inquiries')

@section('content')
    <x-page-header title="Inquiries" :crumbs="['Inquiries' => null]" />

    <nav class="button-strip" aria-label="Inquiry lists">
        @foreach ($filters as $key => $label)
            <a @class(['secondary-button', 'is-active' => $filter === $key]) href="{{ route('sales.inquiries.index', ['filter' => $key]) }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <x-card :flush="true" class="c-resource">
        <x-filters placeholder="Name, e-mail, phone or message…" :reset="route('sales.inquiries.index', ['filter' => $filter])">
            <label class="c-filter"><span>Status</span>
                <select name="status"><option value="">All statuses</option>
                    @foreach (\App\Enums\InquiryStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select>
            </label>
        </x-filters>

        <x-table :rows="$rows" empty="No inquiries here" emptyText="Enquiries from the website arrive here automatically." minWidth="880">
            <x-slot:head>
                <x-th>Received</x-th><x-th>Name</x-th><x-th>Contact</x-th><x-th>Message</x-th><x-th>Assigned to</x-th><x-th>Status</x-th><x-th><span class="sr-only">Actions</span></x-th>
            </x-slot:head>
            @foreach ($rows as $inquiry)
                <tr @class(['row-new' => $inquiry->created_at->gt(now()->subMinutes(30))])>
                    <td class="nowrap muted">{{ fmt_datetime($inquiry->created_at) }}</td>
                    <td><a class="table-link" href="{{ route('sales.inquiries.show', $inquiry->id) }}">{{ $inquiry->name }}</a></td>
                    <td>{{ $inquiry->email }}<small class="c-cell-note">{{ $inquiry->phone }}</small></td>
                    <td class="muted">{{ \Illuminate\Support\Str::limit((string) $inquiry->message, 70) }}</td>
                    <td>{{ $inquiry->assignee?->name ?? 'Unassigned' }}</td>
                    <td><x-badge :status="$inquiry->status->badge()">{{ $inquiry->status->label() }}</x-badge></td>
                    <td><div class="c-row-actions">
                        <a class="secondary-button" href="{{ route('sales.inquiries.show', $inquiry->id) }}">View</a>
                        @perm('inquiry', 'edit')<a class="secondary-button" href="{{ route('sales.inquiries.edit', $inquiry->id) }}">{{ $inquiry->assigned_to ? 'Update' : 'Assign' }}</a>@endperm
                        @if ($inquiry->status->isOpen() && auth()->user()->canDo('booking', 'create'))
                            <a class="secondary-button" href="{{ route('sales.bookings.create', ['inquiry' => $inquiry->id]) }}">Book</a>
                        @endif
                    </div></td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
