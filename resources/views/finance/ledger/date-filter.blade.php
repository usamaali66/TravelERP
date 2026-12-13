{{-- Calendar filter above a ledger table. $keep holds the other filters on the page so they are not lost. --}}
@php($fromName = $fromName ?? 'from')
@php($toName = $toName ?? 'to')
<form method="GET" class="c-toolbar no-print" data-no-guard>
    @foreach (array_filter($keep ?? []) as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <label class="c-filter"><span>From</span><input type="date" name="{{ $fromName }}" value="{{ $from }}"></label>
    <label class="c-filter"><span>To</span><input type="date" name="{{ $toName }}" value="{{ $to }}"></label>
    <x-button type="submit" variant="secondary" icon="filter">Show</x-button>
    @if (($from || $to) && ! empty($clearUrl))
        <a class="text-link" href="{{ $clearUrl }}">Clear dates</a>
    @endif
    {!! $extra ?? '' !!}
</form>
