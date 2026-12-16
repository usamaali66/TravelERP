{{-- Follow-up call list. Each status chip carries its word, not only its colour. --}}
<x-table :rows="$rows" empty="No follow-ups here" emptyText="Scheduled calls for inquiries and payments appear here." minWidth="880">
    <x-slot:head>
        <x-th>Scheduled</x-th><x-th>Call</x-th><x-th>Passenger</x-th><x-th>Assigned to</x-th><x-th>Status</x-th><x-th>Outcome</x-th><x-th><span class="sr-only">Actions</span></x-th>
    </x-slot:head>
    @foreach ($rows as $followUp)
        @php($status = $followUp->status())
        <tr @class(['row-green' => session('completed_follow_up') === $followUp->id])>
            <td class="nowrap">{{ fmt_datetime($followUp->scheduled_at) }}</td>
            <td>{{ $followUp->type->label() }}</td>
            <td class="nowrap">
                <strong>{{ $followUp->customerName() }}</strong>
                @if ($followUp->customerPhone() !== '')
                    <br><a class="table-link" href="tel:{{ preg_replace('/[^0-9+]/', '', $followUp->customerPhone()) }}">{{ $followUp->customerPhone() }}</a>
                @endif
                @if ($followUp->booking_id)
                    <br><a class="table-link" href="{{ route('sales.bookings.show', $followUp->booking_id) }}">Booking {{ $followUp->subject() }}</a>
                @elseif ($followUp->inquiry_id)
                    <br><a class="table-link" href="{{ route('sales.inquiries.show', $followUp->inquiry_id) }}">Open inquiry</a>
                @endif
            </td>
            <td>{{ $followUp->assignee?->name }}</td>
            <td>
                <x-badge :status="$status->badge()" @class(['pulse-soft' => $status === \App\Enums\FollowUpStatus::Yellow, 'pulse-fast tag-red is-new' => $status === \App\Enums\FollowUpStatus::Red])>{{ $status->label() }}</x-badge>
            </td>
            <td class="muted">{{ $followUp->outcome ? lookup_label('followup_outcomes', $followUp->outcome) : '—' }}</td>
            <td><div class="c-row-actions">
                @if ($followUp->completed_at === null)
                    @perm('followup', 'update')
                        <form method="POST" action="{{ route('sales.followups.complete', $followUp->id) }}" class="row" style="gap:6px">
                            @csrf
                            <select name="outcome" aria-label="Outcome" class="perm-scope">
                                <option value="">Outcome…</option>
                                @foreach (\App\Support\Lookup::options('followup_outcomes') as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                            </select>
                            <button type="submit" class="secondary-button">Done</button>
                        </form>
                    @endperm
                @endif
                @perm('followup', 'edit')<a class="secondary-button" href="{{ route('sales.followups.edit', $followUp->id) }}">Edit</a>@endperm
                @perm('followup', 'delete')<a class="secondary-button is-danger" href="{{ route('sales.followups.delete', $followUp->id) }}">Delete</a>@endperm
            </div></td>
        </tr>
    @endforeach
</x-table>
