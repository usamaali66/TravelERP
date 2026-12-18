@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
    <x-page-header title="Notifications" :crumbs="['Notifications' => null]">
        <form method="POST" action="{{ route('notifications.read-all') }}">
            @csrf
            <x-button type="submit" variant="secondary" icon="check" :disabled="$unread < 1">Mark all as read</x-button>
        </form>
    </x-page-header>

    <x-card :flush="true" class="c-resource">
        <x-filters :search="false" :reset="route('notifications.index')">
            <x-form.select name="kind" label="Type" :options="$kinds" :value="request('kind')" placeholder="All types" class="c-filter" />
            <x-form.select name="state" label="Status" :options="['unread' => 'Unread', 'read' => 'Read']" :value="request('state')" placeholder="Read and unread" />
        </x-filters>

        <x-table :rows="$notifications" empty="No notifications" emptyText="Payment alerts, flight reminders and assignments will arrive here." minWidth="640">
            <x-slot:head>
                <x-th>Notification</x-th>
                <x-th>Received</x-th>
                <x-th>Status</x-th>
                <x-th><span class="sr-only">Actions</span></x-th>
            </x-slot:head>
            @foreach ($notifications as $notification)
                @php($data = $notification->data)
                <tr @class(['row-priority' => ($data['priority'] ?? false) && $notification->read_at === null])>
                    <td>
                        <a class="c-record-name" href="{{ route('notifications.open', $notification->id) }}">
                            <span @class(['icon-tile', $data['tile'] ?? 'tile-info'])><x-icon :name="$data['icon'] ?? 'bell'" /></span>
                            <span>{{ $data['title'] ?? 'Notification' }}<small>{{ $data['message'] ?? '' }}</small></span>
                        </a>
                    </td>
                    <td class="muted nowrap">{{ fmt_datetime($notification->created_at) }}</td>
                    <td>
                        @if ($notification->read_at)
                            <x-badge>Read</x-badge>
                        @else
                            <x-badge status="info" :dot="true">Unread</x-badge>
                        @endif
                    </td>
                    <td>
                        <div class="c-row-actions">
                            <a class="secondary-button" href="{{ route('notifications.open', $notification->id) }}">Open</a>
                            @if ($notification->read_at === null)
                                <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                    @csrf
                                    <button type="submit" class="secondary-button">Mark read</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
