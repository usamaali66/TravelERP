{{-- Shared list screen for the simple modules (see App\Http\Controllers\ResourceController). --}}
@extends('layouts.app')
@section('title', $plural)

@section('content')
    <x-page-header :title="$plural" :crumbs="[$plural => null]">
        @if ($exportable)
            <x-button variant="secondary" icon="download" :href="route($routeBase.'.export', request()->query())" data-no-bar>Export CSV</x-button>
        @endif
        @perm($feature, 'create')
            @if (Route::has($routeBase.'.create'))
                <x-button icon="plus" :href="route($routeBase.'.create')">Add {{ \Illuminate\Support\Str::lower($singular) }}</x-button>
            @endif
        @endperm
    </x-page-header>

    <x-card :flush="true" class="c-resource">
        <x-filters :search="$searchable" :placeholder="'Search '.\Illuminate\Support\Str::lower($plural).'…'" :reset="route($routeBase.'.index')">
            @foreach ($filters as $filter)
                <label class="c-filter">
                    <span>{{ $filter['label'] }}</span>
                    <select name="{{ $filter['name'] }}">
                        <option value="">All</option>
                        @foreach ($filter['options'] as $value => $label)
                            <option value="{{ $value }}" @selected((string) request($filter['name']) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </x-filters>

        <x-table :rows="$rows" :empty="'No '.\Illuminate\Support\Str::lower($plural).' yet'" :emptyText="'Add the first '.\Illuminate\Support\Str::lower($singular).' to get started.'">
            <x-slot:head>
                @foreach ($columns as $column)
                    <x-th :sort="($column['sort'] ?? false) ? $column['key'] : null" :numeric="($column['type'] ?? '') === 'money'">{{ $column['label'] }}</x-th>
                @endforeach
                <x-th><span class="sr-only">Actions</span></x-th>
            </x-slot:head>

            @foreach ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        @php($value = isset($column['value']) ? $column['value']($row) : data_get($row, $column['key']))
                        <td @class(['num' => ($column['type'] ?? '') === 'money'])>
                            @switch($column['type'] ?? 'text')
                                @case('active')
                                    <x-badge :status="$value ? 'success' : 'neutral'">{{ $value ? 'Active' : 'Inactive' }}</x-badge>
                                    @break
                                @case('badge')
                                    <x-badge :status="$column['status']($row)">{{ $value }}</x-badge>
                                    @break
                                @case('date')
                                    {{ fmt_date($value) }}
                                    @break
                                @case('datetime')
                                    {{ fmt_datetime($value) }}
                                    @break
                                @case('html')
                                    {!! $value !!}
                                    @break
                                @default
                                    @if ($loop->first)
                                        <strong>{{ $value }}</strong>
                                    @else
                                        {{ $value === null || $value === '' ? '—' : $value }}
                                    @endif
                            @endswitch
                        </td>
                    @endforeach
                    <td>
                        <div class="c-row-actions">
                            @if (Route::has($routeBase.'.show'))
                                <a class="secondary-button" href="{{ route($routeBase.'.show', $row) }}">View</a>
                            @endif
                            @perm($feature, 'edit')
                                @if (Route::has($routeBase.'.edit'))
                                    <a class="secondary-button" href="{{ route($routeBase.'.edit', $row) }}">Edit</a>
                                @endif
                            @endperm
                            @perm($feature, 'delete')
                                @if (Route::has($routeBase.'.delete'))
                                    <a class="secondary-button is-danger" href="{{ route($routeBase.'.delete', $row) }}">Delete</a>
                                @endif
                            @endperm
                        </div>
                    </td>
                </tr>
            @endforeach

            <x-slot:emptyAction>
                @perm($feature, 'create')
                    @if (Route::has($routeBase.'.create'))
                        <x-button icon="plus" :href="route($routeBase.'.create')">Add {{ \Illuminate\Support\Str::lower($singular) }}</x-button>
                    @endif
                @endperm
            </x-slot:emptyAction>
        </x-table>
    </x-card>
@endsection
