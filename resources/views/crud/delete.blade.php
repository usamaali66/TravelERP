{{-- Shared delete confirmation page for the simple modules. --}}
@extends('layouts.app')
@section('title', 'Delete '.\Illuminate\Support\Str::lower($singular))

@section('content')
    <x-page-header :title="'Delete '.\Illuminate\Support\Str::lower($singular)"
        :crumbs="[$plural => $indexUrl ?? route($routeBase.'.index'), 'Delete' => null]" />

    <x-confirm-delete
        :title="'Delete '.(data_get($record, $titleAttribute) ?: 'this '.\Illuminate\Support\Str::lower($singular)).'?'"
        :what="'This '.\Illuminate\Support\Str::lower($singular).' will be removed.'"
        :action="route($routeBase.'.destroy', $record)"
        :cancel="$cancelUrl ?? route($routeBase.'.index')"
        :blocked="$blocked">
        <dl class="c-details">
            @foreach ($summary as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value === '' ? '—' : $value }}</dd></div>
            @endforeach
        </dl>
    </x-confirm-delete>
@endsection
