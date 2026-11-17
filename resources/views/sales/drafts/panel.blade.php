{{-- Drafts tab on a booking: a fanned stack of document cards, plus "new draft" buttons per type. --}}
@perm('booking_draft', 'create')
    @if ($draftTypes->isNotEmpty())
        <div class="row mb">
            @foreach ($draftTypes as $type)
                <x-button variant="secondary" icon="plus" :href="route('sales.drafts.create', ['booking' => $booking->id, 'type' => $type->id])">{{ $type->name }}</x-button>
            @endforeach
        </div>
    @endif
@endperm

@if ($drafts->isEmpty())
    <x-empty-state title="No drafts for this booking" text="Prepare a date-change or e-ticket draft for this booking." />
@else
    <div class="draft-cards">
        @foreach ($drafts as $draft)
            <a class="draft-card fan-stack" href="{{ route('sales.drafts.show', $draft->id) }}">
                <span class="sheet"></span><span class="sheet"></span>
                <span class="sheet front">
                    <x-icon name="file" />
                    <strong>{{ $draft->draft_no }}</strong>
                    <small>{{ $draft->type?->name }}</small>
                    <x-badge :status="$draft->status->badge()" class="chip-step">{{ $draft->status->label() }}</x-badge>
                    <small class="muted">{{ $draft->creator?->name }} · {{ fmt_date($draft->updated_at) }}</small>
                </span>
            </a>
        @endforeach
    </div>
@endif
