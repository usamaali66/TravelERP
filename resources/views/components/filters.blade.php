@props(['search' => true, 'placeholder' => 'Search…', 'reset' => null])
{{-- Filter bar of a list (GET form): search box, any filter controls in the slot, Apply and Reset. --}}
<form method="GET" {{ $attributes->class(['c-toolbar']) }} data-no-guard>
    @foreach (request()->only(['list', 'filter', 'sort', 'dir', 'per_page', 'tab']) as $key => $value)
        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
    @endforeach
    @if ($search)
        <label class="c-search">
            <x-icon name="search" />
            <span class="sr-only">Search</span>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $placeholder }}">
        </label>
    @endif
    {{ $slot }}
    <x-button type="submit" variant="secondary" icon="filter">Apply</x-button>
    @if ($reset)
        <a class="text-link" href="{{ $reset }}">Reset</a>
    @endif
</form>
