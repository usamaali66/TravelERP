{{-- Pagination footer in the template's .c-pagination style. Used by every list. --}}
<footer class="c-pagination">
    <div>
        <span>
            @if ($paginator->total() > 0)
                Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ number_format($paginator->total()) }}
            @else
                No records
            @endif
        </span>
        <form method="GET" data-no-guard data-no-bar>
            @foreach (request()->except(['per_page', 'page']) as $key => $value)
                @if (is_array($value))
                    @foreach ($value as $item)
                        <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
                    @endforeach
                @else
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <label class="sr-only" for="per-page">Rows per page</label>
            <select id="per-page" name="per_page" data-auto-submit>
                @foreach ([10, 25, 50, 100] as $size)
                    <option value="{{ $size }}" @selected($paginator->perPage() === $size)>{{ $size }} per page</option>
                @endforeach
            </select>
        </form>
    </div>

    @if ($paginator->hasPages())
        <nav aria-label="Pagination">
            <a @class(['secondary-button', 'is-disabled' => $paginator->onFirstPage()]) href="{{ $paginator->previousPageUrl() ?? '#' }}" @if ($paginator->onFirstPage()) aria-disabled="true" tabindex="-1" @endif rel="prev">Previous</a>
            <span class="page-current" aria-current="page">{{ $paginator->currentPage() }}</span>
            <span>of {{ $paginator->lastPage() }}</span>
            <a @class(['secondary-button', 'is-disabled' => ! $paginator->hasMorePages()]) href="{{ $paginator->nextPageUrl() ?? '#' }}" @if (! $paginator->hasMorePages()) aria-disabled="true" tabindex="-1" @endif rel="next">Next</a>
        </nav>
    @endif
</footer>
