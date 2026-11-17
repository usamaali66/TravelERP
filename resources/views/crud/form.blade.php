{{-- Shared add / edit form for the simple modules (see App\Http\Controllers\ResourceController). --}}
@extends('layouts.app')
@section('title', ($record ? 'Edit ' : 'Add ').\Illuminate\Support\Str::lower($singular))

@section('content')
    <x-page-header :title="($record ? 'Edit ' : 'Add ').\Illuminate\Support\Str::lower($singular)"
        :crumbs="[$plural => route($routeBase.'.index'), ($record ? 'Edit' : 'Add') => null]" />

    <x-card>
        @if ($formHelp)
            <p class="c-section-copy">{{ $formHelp }}</p>
        @endif

        <form method="POST" action="{{ $record ? route($routeBase.'.update', $record) : route($routeBase.'.store') }}" class="c-form" enctype="multipart/form-data">
            @csrf
            @if ($record)
                @method('PUT')
            @endif

            <div class="c-form-grid">
                @foreach ($fields as $field)
                    @include('crud.field', ['field' => $field, 'record' => $record])
                @endforeach
            </div>

            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="route($routeBase.'.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">{{ $record ? 'Save changes' : 'Add '.\Illuminate\Support\Str::lower($singular) }}</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
