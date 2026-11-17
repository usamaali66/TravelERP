@extends('layouts.app')
@section('title', 'Inquiry · '.$inquiry->name)

@section('content')
    <x-page-header :title="$inquiry->name" :crumbs="['Inquiries' => route('sales.inquiries.index'), $inquiry->name => null]">
        @perm('inquiry', 'edit')
            <x-button variant="secondary" icon="user" :href="route('sales.inquiries.edit', $inquiry->id)">Assign / status</x-button>
        @endperm
        @if ($inquiry->status->isOpen() && auth()->user()->canDo('booking', 'create'))
            <x-button icon="plane" :href="route('sales.bookings.create', ['inquiry' => $inquiry->id])">Convert to booking</x-button>
        @endif
        @perm('inquiry', 'delete')
            <x-button variant="danger" icon="trash" :href="route('sales.inquiries.delete', $inquiry->id)">Delete</x-button>
        @endperm
    </x-page-header>

    <div class="grid-side">
        <div class="stack">
            <x-card title="Message">
                <p style="white-space: pre-line; line-height: 1.7">{{ $inquiry->message ?: 'No message.' }}</p>
                @if ($inquiry->source_url)
                    <p class="muted mt">Sent from {{ $inquiry->source_url }}</p>
                @endif
            </x-card>
            <x-card title="Follow-ups">
                @include('sales.followups.panel', ['followUps' => $inquiry->followUps, 'inquiry' => $inquiry])
            </x-card>
            <x-card title="History">
                @include('partials.audit-timeline', ['entries' => $history, 'empty' => 'No changes yet.'])
            </x-card>
        </div>
        <x-card anim="slide-left">
            <dl class="c-details" style="grid-template-columns: 1fr; margin-top: 0">
                <div><dt>Status</dt><dd><x-badge :status="$inquiry->status->badge()">{{ $inquiry->status->label() }}</x-badge></dd></div>
                <div><dt>E-mail</dt><dd>{{ $inquiry->email ?: '—' }}</dd></div>
                <div><dt>Phone</dt><dd>{{ $inquiry->phone ?: '—' }}</dd></div>
                <div><dt>Received</dt><dd>{{ fmt_datetime($inquiry->created_at) }}</dd></div>
                <div><dt>Assigned to</dt><dd>@if ($inquiry->assignee)<span @class(['c-avatar', 'avatar-sm', 'avatar-glide' => session('inquiry_assigned') === $inquiry->id]) aria-hidden="true">{{ $inquiry->assignee->initials() }}</span> @endif{{ $inquiry->assignee?->name ?? 'Unassigned' }}@if ($inquiry->assigned_at)<small class="c-cell-note">by {{ $inquiry->assigner?->name }} · {{ fmt_datetime($inquiry->assigned_at) }}</small>@endif</dd></div>
                @if ($inquiry->convertedBooking)
                    <div><dt>Booking</dt><dd>{{ $inquiry->convertedBooking->invoice_no }}</dd></div>
                @endif
            </dl>
        </x-card>
    </div>
@endsection
