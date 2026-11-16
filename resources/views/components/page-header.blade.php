@props(['title', 'crumbs' => []])
{{-- Page heading in the template's .commerce-heading style. $crumbs: [label => url|null]. --}}
<header class="commerce-heading" data-anim="fade-in">
    <div>
        <nav class="commerce-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('dashboard') }}">Dashboard</a>
            @foreach ($crumbs as $label => $url)
                <x-icon name="chevron-right" />
                @if ($url)
                    <a href="{{ $url }}">{{ $label }}</a>
                @else
                    <span>{{ $label }}</span>
                @endif
            @endforeach
        </nav>
        <h1>{{ $title }}<span>.</span></h1>
    </div>
    <div class="commerce-heading-actions">{{ $slot }}</div>
</header>
