{{-- Follow-up status tags. Each tag shows its word and count (colour is never the only signal) and filters the list. --}}
<div class="tag-strip" role="group" aria-label="Follow-up status">
    @foreach (\App\Enums\FollowUpStatus::cases() as $status)
        @php($count = $counts[$status->value] ?? 0)
        <a @class([
                'followup-tag', 'tag-'.$status->value,
                'is-active' => ($active ?? null) === $status->value,
                'pulse-soft' => $status === \App\Enums\FollowUpStatus::Yellow && $count > 0,
                'pulse-fast' => $status === \App\Enums\FollowUpStatus::Red && $count > 0,
            ])
            href="{{ route('sales.followups.index', [...($keep ?? []), 'status' => $status->value]) }}">
            <i aria-hidden="true"></i>
            <span>{{ $status->label() }}</span>
            <b data-count-to="{{ $count }}">{{ $count }}</b>
        </a>
    @endforeach
    @if ($active ?? null)
        <a class="text-link" href="{{ route('sales.followups.index', $keep ?? []) }}">Show all</a>
    @endif
</div>
