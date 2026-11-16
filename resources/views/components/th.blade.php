@props(['sort' => null, 'numeric' => false])
{{-- Table header cell. With sort="column" it becomes a sortable link (?sort=&dir=) whose arrow rotates. --}}
@php
    $current = request('sort');
    $direction = request('dir', 'desc') === 'asc' ? 'asc' : 'desc';
    $active = $sort !== null && $current === $sort;
    $next = $active && $direction === 'asc' ? 'desc' : 'asc';
@endphp
<th scope="col" {{ $attributes->class(['num' => $numeric]) }} @if ($active) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
    @if ($sort)
        <a href="{{ request()->fullUrlWithQuery(['sort' => $sort, 'dir' => $next, 'page' => null]) }}">
            {{ $slot }}
            <x-icon :name="$active ? 'arrow-up' : 'sort'" class="sort-icon" />
        </a>
    @else
        {{ $slot }}
    @endif
</th>
