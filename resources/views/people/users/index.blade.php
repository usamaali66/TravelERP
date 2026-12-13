@extends('layouts.app')
@section('title', 'Users')

@section('content')
    <x-page-header title="Users" :crumbs="['Users' => null]">
        @perm('user', 'create')
            <x-button icon="plus" :href="route('people.users.create')">Add user</x-button>
        @endperm
    </x-page-header>

    <x-card :flush="true" class="c-resource">
        <x-filters placeholder="Search name, e-mail or phone…" :reset="route('people.users.index')">
            <label class="c-filter"><span>Role</span>
                <select name="role">
                    <option value="">All roles</option>
                    @foreach ($roles as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('role') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="c-filter"><span>Department</span>
                <select name="department">
                    <option value="">All departments</option>
                    @foreach ($departments as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('department') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            @if ($managers->isNotEmpty())
                <label class="c-filter"><span>Manager</span>
                    <select name="manager">
                        <option value="">All managers</option>
                        @foreach ($managers as $id => $name)
                            <option value="{{ $id }}" @selected((string) request('manager') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="c-filter"><span>Status</span>
                <select name="status">
                    <option value="">Active and inactive</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
            </label>
        </x-filters>

        <x-table :rows="$users" empty="No users found" emptyText="Try a different search or filter." minWidth="960">
            <x-slot:head>
                <x-th sort="name">User</x-th>
                <x-th>Role</x-th>
                <x-th>Department</x-th>
                <x-th>Designation</x-th>
                <x-th>Manager</x-th>
                <x-th sort="last_seen_at">Last seen</x-th>
                <x-th>Status</x-th>
                <x-th><span class="sr-only">Actions</span></x-th>
            </x-slot:head>
            @foreach ($users as $user)
                <tr>
                    <td>
                        <a class="c-record-name user-card" href="{{ route('people.users.show', $user->id) }}">
                            <span class="c-avatar">
                                @if ($user->photo_path)
                                    <img alt="" src="{{ route('profile.photo', $user->id) }}">
                                @else
                                    {{ $user->initials() }}
                                @endif
                            </span>
                            <span>
                                {{ $user->name }}
                                <small>{{ $user->email }}</small>
                            </span>
                        </a>
                    </td>
                    <td><x-badge status="info">{{ $user->role?->name ?? 'No role' }}</x-badge></td>
                    <td>{{ $user->department?->name ?? '—' }}</td>
                    <td>{{ $user->designation?->name ?? '—' }}</td>
                    <td>{{ $user->manager?->name ?? '—' }}</td>
                    <td class="nowrap">
                        <span @class(['online-dot', 'is-online' => $user->isOnline()]) title="{{ $user->isOnline() ? 'Online' : 'Offline' }}"></span>
                        <span class="muted">{{ $user->isOnline() ? 'Online' : ($user->last_seen_at ? $user->last_seen_at->diffForHumans() : 'Never') }}</span>
                    </td>
                    <td><x-badge :status="$user->is_active ? 'success' : 'neutral'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                    <td>
                        <div class="c-row-actions">
                            <a class="secondary-button" href="{{ route('people.users.show', $user->id) }}">View</a>
                            @perm('user', 'edit')
                                <a class="secondary-button" href="{{ route('people.users.edit', $user->id) }}">Edit</a>
                            @endperm
                            @perm('user', 'delete')
                                <a class="secondary-button is-danger" href="{{ route('people.users.delete', $user->id) }}">Delete</a>
                            @endperm
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
