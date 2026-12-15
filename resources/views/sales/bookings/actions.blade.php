{{--
    What can be done with one booking, on the detail page and on the Edit form.
    $assignable: agents the file may be given to (empty on the Edit form, which has its own Agent field).
--}}
@php($detail = request()->routeIs('sales.bookings.show') ? '' : route('sales.bookings.show', $booking->id))
<nav class="button-strip" aria-label="Booking actions">
    <a class="secondary-button" href="{{ route('sales.bookings.invoice', $booking->id) }}" target="_blank" rel="noopener"><x-icon name="receipt" /> Invoice</a>
    @perm('booking', 'edit')
        @if (($next = $booking->stage->next()) && in_array($next, app(\App\Services\Booking\BookingService::class)->stageMoves($booking, auth()->user()), true))
            <form method="POST" action="{{ route('sales.bookings.stage', $booking->id) }}" data-stage-form>
                @csrf
                <input type="hidden" name="stage" value="{{ $next->value }}">
                <button type="submit" class="secondary-button"><x-icon name="arrow-right" /> To {{ $next->label() }}</button>
            </form>
        @endif
    @endperm
    <a class="secondary-button" href="{{ $detail }}#tab-notes" data-open-tab="tab-notes"><x-icon name="note" /> Note</a>
    <a class="secondary-button" href="{{ $detail }}#tab-payments" data-open-tab="tab-payments"><x-icon name="card" /> Payments</a>
    @perm('booking', 'create')
        <form method="POST" action="{{ route('sales.bookings.duplicate', $booking->id) }}" data-duplicate>
            @csrf
            <button type="submit" class="secondary-button" title="Duplicate file"><x-icon name="copy" /> Duplicate</button>
        </form>
    @endperm
    @if ($assignable->isNotEmpty())
        <button type="button" class="secondary-button" data-dialog-open="#assign-file"><x-icon name="users" /> Assign file</button>
    @endif
    @perm('booking', 'delete')
        <a class="secondary-button is-danger" href="{{ route('sales.bookings.delete', $booking->id) }}"><x-icon name="trash" /> Delete</a>
    @endperm
</nav>

@if ($assignable->isNotEmpty())
    <x-modal id="assign-file" title="Assign file to another agent">
        <form method="POST" action="{{ route('sales.bookings.assign', $booking->id) }}" class="c-form" style="margin-top:0">
            @csrf
            <p class="muted">{{ $booking->invoice_no }} is with <strong>{{ $booking->creator?->name ?? 'nobody' }}</strong>. The drafts and open follow-up calls move with the file, and the new agent gets a notification.</p>
            <x-form.select name="agent_id" label="New agent" :options="$assignable->except($booking->created_by)->all()" :required="true" />
            <div class="row"><x-button type="submit" icon="check">Assign file</x-button></div>
        </form>
    </x-modal>
@endif
