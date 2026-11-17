{{-- Follow-ups of one inquiry or booking. --}}
@perm('followup', 'create')
    <div class="row mb">
        <x-button variant="secondary" icon="phone" :href="route('sales.followups.create', isset($booking) ? ['booking' => $booking->id] : ['inquiry' => $inquiry->id])">Schedule a call</x-button>
    </div>
@endperm
@include('sales.followups.table', ['rows' => $followUps->sortBy('scheduled_at')->values()])
