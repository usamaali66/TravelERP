@extends('layouts.app')
@section('title', $draft->draft_no)

@section('content')
    <x-page-header :title="$draft->draft_no.' · '.$draft->type->name" :crumbs="['Booking drafts' => route('sales.drafts.index'), $draft->draft_no => null]">
        <x-button variant="secondary" icon="print" :href="route('sales.drafts.print', $draft->id)" data-no-bar>Print / PDF</x-button>
        <form method="POST" action="{{ route('sales.drafts.email', $draft->id) }}">@csrf<x-button type="submit" variant="secondary" icon="mail">E-mail to customer</x-button></form>
        @if ($draft->status !== \App\Enums\DraftStatus::Applied)
            @perm('booking_draft', 'edit')
                <x-button variant="secondary" icon="edit" :href="route('sales.drafts.edit', $draft->id)">Edit</x-button>
            @endperm
            @if ($draft->type->isDateChange() && auth()->user()->canDo('booking_draft', 'update') && auth()->user()->canDo('booking', 'edit'))
                <form method="POST" action="{{ route('sales.drafts.apply', $draft->id) }}">@csrf<x-button type="submit" icon="check">Apply to booking</x-button></form>
            @endif
        @endif
        @perm('booking_draft', 'delete')
            <x-button variant="danger" icon="trash" :href="route('sales.drafts.delete', $draft->id)">Delete</x-button>
        @endperm
    </x-page-header>

    <div class="grid-side">
        <x-card>
            <div class="row-between mb">
                <span>Booking <a class="table-link" href="{{ route('sales.bookings.show', $draft->booking_id) }}">{{ $draft->booking->invoice_no }}</a> · {{ $draft->booking->customer_name }}</span>
                <x-badge :status="$draft->status->badge()" class="chip-step">{{ $draft->status->label() }}</x-badge>
            </div>
            @include('sales.drafts.values', ['draft' => $draft])
            @if ($draft->notes)
                <h3 class="mt">Internal notes</h3><p class="mt" style="white-space:pre-line">{{ $draft->notes }}</p>
            @endif
            @if ($draft->documents->isNotEmpty())
                <h3 class="mt">Attachments</h3>
                <div class="row mt">
                    @foreach ($draft->documents as $document)
                        <a class="secondary-button btn-sm" href="{{ route('sales.documents.show', $document->id) }}" data-no-bar><x-icon name="paperclip" /> {{ $document->original_name }}</a>
                    @endforeach
                </div>
            @endif
        </x-card>

        <div class="stack">
            @if ($draft->status !== \App\Enums\DraftStatus::Applied)
                @perm('booking_draft', 'update')
                    <x-card title="Status" anim="slide-left">
                        <form method="POST" action="{{ route('sales.drafts.status', $draft->id) }}" class="stack" style="gap:10px">
                            @csrf
                            <div class="choice-row">
                                @foreach ([\App\Enums\DraftStatus::Draft, \App\Enums\DraftStatus::Sent, \App\Enums\DraftStatus::Approved, \App\Enums\DraftStatus::Rejected] as $status)
                                    <label class="choice-pill"><input type="radio" name="status" value="{{ $status->value }}" @checked($draft->status === $status)><span>{{ $status->label() }}</span></label>
                                @endforeach
                            </div>
                            <div><x-button type="submit" variant="secondary">Change status</x-button></div>
                        </form>
                    </x-card>
                @endperm
            @endif
            <x-card title="History">
                @include('partials.audit-timeline', ['entries' => $history, 'empty' => 'No changes yet.'])
            </x-card>
        </div>
    </div>
@endsection
