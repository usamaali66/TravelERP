@extends('layouts.app')
@section('title', 'Inquiry · '.$inquiry->name)

@section('content')
    <x-page-header :title="$inquiry->name" :crumbs="['Inquiries' => route('sales.inquiries.index'), $inquiry->name => null]">
        @perm('inquiry', 'edit')
            <x-button variant="secondary" icon="edit" :href="route('sales.inquiries.edit', $inquiry->id)">Edit / assign</x-button>
        @endperm
        @if ($inquiry->status->isOpen() && auth()->user()->canDo('booking', 'create'))
            <x-button icon="plane" :href="route('sales.bookings.create', ['inquiry' => $inquiry->id])">Convert to booking</x-button>
        @endif
        @perm('inquiry', 'delete')
            <x-button variant="danger" icon="trash" :href="route('sales.inquiries.delete', $inquiry->id)">Delete</x-button>
        @endperm
    </x-page-header>

    {{-- The newest note, always visible under the client name (all notes are in the Notes card), as on bookings. --}}
    @php($latestNote = $inquiry->notes->first())
    <section class="glass-card latest-note mb" data-anim="fade-up" id="latest-note" aria-label="Latest note">
        <span class="latest-note-icon" aria-hidden="true"><x-icon name="note" /></span>
        <div class="latest-note-body">
            @if ($latestNote)
                <div class="latest-note-head">
                    <strong>Latest note</strong>
                    <small>{{ $latestNote->author?->name ?? 'Website' }} · {{ fmt_datetime($latestNote->created_at) }}</small>
                </div>
                <p>{{ $latestNote->body }}</p>
            @else
                <div class="latest-note-head"><strong>Latest note</strong></div>
                <p class="muted">No notes yet.</p>
            @endif
        </div>
        <a class="secondary-button btn-sm" href="#inquiry-notes">
            {{ $latestNote ? 'All notes ('.$inquiry->notes->count().')' : 'Add a note' }}
        </a>
    </section>

    <div class="grid-side">
        <div class="stack">
            <x-card title="Travel details">
                <dl class="c-details" style="margin-top: 0">
                    <div><dt>Departure</dt><dd>{{ $inquiry->departure ?: '—' }}</dd></div>
                    <div><dt>Destination</dt><dd>{{ $inquiry->destination ?: '—' }}</dd></div>
                    <div><dt>Departure date</dt><dd>{{ fmt_date($inquiry->departure_date) }}</dd></div>
                    <div><dt>Return date</dt><dd>{{ fmt_date($inquiry->return_date) }}</dd></div>
                    <div><dt>Passengers</dt><dd>{{ $inquiry->passengers_count ?? '—' }}</dd></div>
                </dl>
            </x-card>
            <x-card title="Notes" id="inquiry-notes">
                <form method="POST" action="{{ route('sales.inquiries.notes', $inquiry->id) }}" class="c-form" style="margin-top:0">
                    @csrf
                    <x-form.textarea name="body" label="Add a note" :rows="3" :required="true" />
                    <div><x-button type="submit" icon="note">Add note</x-button></div>
                </form>
                <div class="timeline notes mt" data-anim-stagger>
                    @forelse ($inquiry->notes as $note)
                        <article class="timeline-item">
                            <strong>{{ $note->author?->name ?? 'Website' }}</strong>
                            <small>{{ fmt_datetime($note->created_at) }}</small>
                            <p>{{ $note->body }}</p>
                        </article>
                    @empty
                        <p class="muted">No notes yet.</p>
                    @endforelse
                </div>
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
                <div><dt>Stage</dt><dd><x-badge :status="$inquiry->status->badge()">{{ $inquiry->status->label() }}</x-badge></dd></div>
                <div><dt>E-mail</dt><dd>{{ $inquiry->email ?: '—' }}</dd></div>
                <div><dt>Mobile number</dt><dd>{{ $inquiry->phone ?: '—' }}</dd></div>
                <div><dt>Date</dt><dd>{{ fmt_date($inquiry->inquiry_date) }}</dd></div>
                <div><dt>Added by</dt><dd>{{ $inquiry->creator?->name ?? 'Website' }}<small class="c-cell-note">{{ fmt_datetime($inquiry->created_at) }}</small></dd></div>
                <div><dt>Assigned to</dt><dd>@if ($inquiry->assignee)<span @class(['c-avatar', 'avatar-sm', 'avatar-glide' => session('inquiry_assigned') === $inquiry->id]) aria-hidden="true">{{ $inquiry->assignee->initials() }}</span> @endif{{ $inquiry->assignee?->name ?? 'Unassigned' }}@if ($inquiry->assigned_at)<small class="c-cell-note">by {{ $inquiry->assigner?->name }} · {{ fmt_datetime($inquiry->assigned_at) }}</small>@endif</dd></div>
                @if ($inquiry->convertedBooking)
                    <div><dt>Booking</dt><dd>{{ $inquiry->convertedBooking->invoice_no }}</dd></div>
                @endif
            </dl>
        </x-card>
    </div>
@endsection
