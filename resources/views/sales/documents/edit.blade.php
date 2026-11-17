@extends('layouts.app')
@section('title', 'Replace document')

@section('content')
    @php($booking = $document->booking())
    <x-page-header title="Replace document" :crumbs="['Bookings' => route('sales.bookings.index'), (string) $booking?->invoice_no => $booking ? route('sales.bookings.show', $booking->id).'#tab-documents' : null, 'Replace' => null]" />

    <x-card :subtitle="'Current file: '.$document->original_name.' ('.$document->humanSize().')'">
        <form method="POST" action="{{ route('sales.documents.update', $document->id) }}" enctype="multipart/form-data" class="c-form">
            @csrf
            @method('PUT')
            <div class="c-form-grid">
                <x-form.file name="file" label="New file" hint="Leave empty to only change the folder." />
                <x-form.select name="category" label="Folder" :options="$categories" :value="$document->category" :required="true" :placeholder="false" />
            </div>
            <div class="c-form-footer">
                <span>The old file is removed when a new one is uploaded.</span>
                <div class="row">
                    <x-button variant="secondary" :href="$booking ? route('sales.bookings.show', $booking->id).'#tab-documents' : route('sales.bookings.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">Save</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
