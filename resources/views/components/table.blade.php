@props(['rows' => null, 'empty' => 'Nothing here yet', 'emptyText' => 'Records will appear here once they are added.', 'minWidth' => null])
{{--
    List table in the template's .c-table style: header slot ($head), body slot, empty state and pagination footer.
    Pass the paginator (or collection) as :rows so the empty state and footer are handled here.
--}}
@php($isEmpty = $rows !== null && (method_exists($rows, 'isEmpty') ? $rows->isEmpty() : count($rows) === 0))
<div id="resource-results">
    @if ($isEmpty)
        <x-empty-state :title="$empty" :text="$emptyText">{{ $emptyAction ?? '' }}</x-empty-state>
    @else
        <div class="table-scroll c-table-scroll">
            <table {{ $attributes->class(['c-table']) }} @if ($minWidth) style="min-width: {{ (int) $minWidth }}px" @endif>
                <thead>
                    <tr>{{ $head }}</tr>
                </thead>
                <tbody class="stagger-rows">
                    {{ $slot }}
                </tbody>
                @isset($foot)
                    <tfoot>{{ $foot }}</tfoot>
                @endisset
            </table>
        </div>
    @endif

    @if ($rows instanceof \Illuminate\Contracts\Pagination\Paginator)
        {{ $rows->withQueryString()->links() }}
    @endif
</div>
