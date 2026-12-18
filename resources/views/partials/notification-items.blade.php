@forelse ($notifications as $notification)
    @php($data = $notification->data)
    <a @class(['header-notification', 'is-unread' => $notification->read_at === null, 'is-priority' => ($data['priority'] ?? false) && $notification->read_at === null]) href="{{ route('notifications.open', $notification->id) }}">
        <span @class(['icon-tile', $data['tile'] ?? 'tile-info'])><x-icon :name="$data['icon'] ?? 'bell'" /></span>
        <span>
            <strong>{{ $data['title'] ?? 'Notification' }}</strong>
            <small>{{ $data['message'] ?? '' }}</small>
            <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->diffForHumans() }}</time>
        </span>
        @if ($notification->read_at === null)
            <span class="unread-dot" aria-label="Unread"></span>
        @endif
    </a>
@empty
    <p class="popover-empty muted">You are all caught up.</p>
@endforelse
