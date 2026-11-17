{{-- Customer history: earlier files with invoice, route, date, sale, stage, agent. Clickable only when in scope. --}}
@if ($history->isEmpty())
    <p class="muted">No other files for this customer yet.</p>
@else
    <div class="timeline" data-anim-stagger>
        @foreach ($history as $file)
            <article class="timeline-item">
                <strong>
                    File {{ $loop->iteration }} ·
                    @if ($canOpen($file))
                        <a class="table-link" href="{{ route('sales.bookings.show', $file->id) }}">{{ $file->invoice_no }}</a>
                    @else
                        {{ $file->invoice_no }}
                    @endif
                    @if ($file->trashed()) <x-badge>Deleted</x-badge> @endif
                </strong>
                <small>
                    {{ $file->route() }} · departs {{ fmt_date($file->departure_date) }} · {{ money($file->sale_price) }}
                    · <x-badge :status="$file->stage->badge()">{{ $file->stage->label() }}</x-badge>
                    · {{ $file->creator?->name }}
                </small>
            </article>
        @endforeach
    </div>
@endif
