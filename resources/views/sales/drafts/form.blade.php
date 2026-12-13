@extends('layouts.app')
@section('title', ($draft->exists ? 'Edit ' : 'New ').$type->name)

@section('content')
    <x-page-header :title="($draft->exists ? 'Edit ' : 'New ').$type->name"
        :crumbs="['Booking drafts' => route('sales.drafts.index'), $booking->invoice_no => route('sales.bookings.show', $booking->id).'#tab-drafts', ($draft->exists ? $draft->draft_no : 'New') => null]" />

    <x-card :subtitle="'Booking '.$booking->invoice_no.' · '.$booking->customer_name.' · '.$booking->route()">
        <form method="POST" action="{{ $draft->exists ? route('sales.drafts.update', $draft->id) : route('sales.drafts.store') }}" enctype="multipart/form-data" class="c-form">
            @csrf
            @if ($draft->exists)
                @method('PUT')
            @else
                <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                <input type="hidden" name="draft_type_id" value="{{ $type->id }}">
            @endif
            <div class="c-form-grid">
                @foreach ($type->fields() as $field)
                    @php($name = 'data['.$field['key'].']')
                    @php($value = $draft->data[$field['key']] ?? null)
                    @switch($field['type'])
                        @case('textarea')
                            <x-form.textarea :name="$name" :label="$field['label']" :value="$value" :required="! empty($field['required'])" :rows="empty($field['template']) ? 4 : 7" :hint="empty($field['template']) ? null : 'Written from the booking. Words in {curly brackets} are filled in from the fields of this draft; you can change any of the text.'" />
                            @break
                        @case('date')
                            <x-form.date :name="$name" :label="$field['label']" :value="$value" :required="! empty($field['required'])" />
                            @break
                        @case('number')
                            <x-form.input :name="$name" type="number" step="0.01" :label="$field['label']" :value="$value" :required="! empty($field['required'])" />
                            @break
                        @case('select')
                            <x-form.select :name="$name" :label="$field['label']" :options="array_combine($field['options'] ?? [], $field['options'] ?? [])" :value="$value" :required="! empty($field['required'])" />
                            @break
                        @case('file')
                            <x-form.file :name="$name" :label="$field['label']" />
                            @break
                        @default
                            <x-form.input :name="$name" :label="$field['label']" :value="$value" :required="! empty($field['required'])" />
                    @endswitch
                @endforeach
                <x-form.textarea name="notes" label="Internal notes" :value="$draft->notes" :rows="3" />
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="$draft->exists ? route('sales.drafts.show', $draft->id) : route('sales.bookings.show', $booking->id).'#tab-drafts'">Cancel</x-button>
                    <x-button type="submit" icon="check">{{ $draft->exists ? 'Save draft' : 'Create draft' }}</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
