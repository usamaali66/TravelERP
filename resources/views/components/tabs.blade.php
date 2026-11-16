@props(['tabs', 'active' => null, 'hash' => true])
{{-- Tab list with a sliding underline. $tabs: [panelId => label] or [panelId => ['label' => ..., 'count' => n]]. --}}
<div class="tabs" role="tablist" data-tabs @if ($hash) data-tabs-hash @endif>
    @foreach ($tabs as $id => $tab)
        @php($label = is_array($tab) ? $tab['label'] : $tab)
        <button type="button" role="tab" id="tab-{{ $id }}" aria-controls="{{ $id }}" aria-selected="{{ ($active ?? array_key_first($tabs)) === $id ? 'true' : 'false' }}">
            {{ $label }}
            @if (is_array($tab) && isset($tab['count']))
                <span class="tab-count">{{ $tab['count'] }}</span>
            @endif
        </button>
    @endforeach
    <span class="tabs-underline" aria-hidden="true"></span>
</div>
