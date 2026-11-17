@extends('layouts.app')
@section('title', 'Roles')

@section('content')
    <x-page-header title="Roles" :crumbs="['Roles' => null]">
        @perm('role', 'create')
            <x-button icon="plus" :href="route('people.roles.create')">Add role</x-button>
        @endperm
    </x-page-header>

    <x-card :flush="true" class="c-resource">
        <x-table :rows="$roles" empty="No roles yet" minWidth="560">
            <x-slot:head>
                <x-th>Role</x-th>
                <x-th>Users</x-th>
                <x-th>Type</x-th>
                <x-th><span class="sr-only">Actions</span></x-th>
            </x-slot:head>
            @foreach ($roles as $role)
                <tr>
                    <td><strong>{{ $role->name }}</strong></td>
                    <td>{{ $role->users_count }}</td>
                    <td>
                        @if ($role->isCreator())
                            <x-badge status="info"><x-icon name="lock" style="width:12px;height:12px" /> Locked</x-badge>
                        @else
                            <x-badge>Editable</x-badge>
                        @endif
                    </td>
                    <td>
                        <div class="c-row-actions">
                            @if ($role->isCreator())
                                <span class="muted">All switches on, scope All</span>
                            @else
                                @perm('role', 'edit')
                                    <a class="secondary-button" href="{{ route('people.roles.edit', $role->id) }}">Edit</a>
                                @endperm
                                @perm('role', 'delete')
                                    <a class="secondary-button is-danger" href="{{ route('people.roles.delete', $role->id) }}">Delete</a>
                                @endperm
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
@endsection
