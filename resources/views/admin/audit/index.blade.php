@extends('layouts.app')
@section('title', $archive ? 'Audit archive' : 'Audit trail')

@section('content')
    <x-page-header :title="$archive ? 'Audit archive' : 'Audit trail'" :crumbs="['Audit trail' => route('admin.audit.index'), ($archive ? 'Archive' : 'Entries') => null]">
        <x-button variant="secondary" icon="download" :href="route('admin.audit.export', [...request()->query(), 'archive' => $archive ? 1 : null])" data-no-bar>Export CSV</x-button>
    </x-page-header>

    <nav class="button-strip" aria-label="Audit lists">
        <a @class(['secondary-button', 'is-active' => ! $archive]) href="{{ route('admin.audit.index') }}">Entries</a>
        <a @class(['secondary-button', 'is-active' => $archive]) href="{{ route('admin.audit.archive') }}"><x-icon name="lock" /> Archive (cleared bookings)</a>
    </nav>

    <div class="alert alert-info mb"><x-icon name="info" /><span>Read-only. Entries can never be changed or deleted{{ $archive ? '; these belong to bookings that reached Clear' : '' }}.</span></div>

    <x-card :flush="true" class="c-resource">
        <form method="GET" class="c-toolbar" data-no-guard>
            <label class="c-filter"><span>User</span>
                <select name="user"><option value="">Everyone</option>@foreach ($users as $id => $name)<option value="{{ $id }}" @selected((string) request('user') === (string) $id)>{{ $name }}</option>@endforeach</select>
            </label>
            <label class="c-filter"><span>Record type</span>
                <select name="type"><option value="">All</option>@foreach ($types as $type => $label)<option value="{{ $type }}" @selected(request('type') === $type)>{{ $label }}</option>@endforeach</select>
            </label>
            <label class="c-filter"><span>Event</span>
                <select name="event"><option value="">All</option>@foreach ($events as $event)<option value="{{ $event }}" @selected(request('event') === $event)>{{ str_replace('_', ' ', $event) }}</option>@endforeach</select>
            </label>
            <label class="c-filter"><span>Record</span><input type="search" name="record" value="{{ request('record') }}" placeholder="YFHL41, name, id"></label>
            <label class="c-filter"><span>IP address</span><input type="search" name="ip" value="{{ request('ip') }}"></label>
            <label class="c-filter"><span>From</span><input type="date" name="from" value="{{ request('from') }}"></label>
            <label class="c-filter"><span>To</span><input type="date" name="to" value="{{ request('to') }}"></label>
            <x-button type="submit" variant="secondary" icon="filter">Apply</x-button>
            <a class="text-link" href="{{ $archive ? route('admin.audit.archive') : route('admin.audit.index') }}">Reset</a>
        </form>

        <div style="padding: 0 14px 14px">
            @if ($rows->isEmpty())
                <x-empty-state title="No entries" text="Changes made in the portal are recorded here." />
            @else
                @include('partials.audit-timeline', ['entries' => $rows])
            @endif
            {{ $rows->withQueryString()->links() }}
        </div>
    </x-card>
@endsection
