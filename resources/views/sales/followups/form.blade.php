@extends('layouts.app')
@section('title', $followUp->exists ? 'Edit follow-up' : 'Schedule a call')

@section('content')
    <x-page-header :title="$followUp->exists ? 'Edit follow-up' : 'Schedule a call'" :crumbs="['Follow-up' => route('sales.followups.index'), ($followUp->exists ? 'Edit' : 'New') => null]" />

    <x-card :subtitle="$followUp->booking_id || $followUp->inquiry_id ? 'About '.$followUp->subject() : 'A general call'">
        <form method="POST" action="{{ $followUp->exists ? route('sales.followups.update', $followUp->id) : route('sales.followups.store') }}" class="c-form">
            @csrf
            @if ($followUp->exists)
                @method('PUT')
            @else
                <input type="hidden" name="inquiry_id" value="{{ $followUp->inquiry_id }}">
                <input type="hidden" name="booking_id" value="{{ $followUp->booking_id }}">
            @endif
            <div class="c-form-grid">
                <x-form.input name="passenger_name" label="Passenger name" :value="$followUp->passenger_name" maxlength="150" autocomplete="off" />
                <x-form.input name="passenger_phone" type="tel" label="Passenger contact number" :value="$followUp->passenger_phone" maxlength="40" autocomplete="off" />
                <x-form.select name="type" label="Call" :options="$types" :value="$followUp->type" :required="true" :placeholder="false" />
                <x-form.date name="scheduled_at" type="datetime-local" label="When" :value="$followUp->scheduled_at?->copy()->timezone(company_tz())" :required="true" hint="Company time" />
                <x-form.select name="assigned_to" label="Assigned to" :options="$assignable->all()" :value="$followUp->assigned_to" :required="true" :placeholder="false" />
                <x-form.textarea name="notes" label="Notes" :value="$followUp->notes" :rows="3" />
            </div>
            <div class="c-form-footer">
                <span>@if ($followUp->exists)Status: <x-badge :status="$followUp->status()->badge()">{{ $followUp->status()->label() }}</x-badge>@endif</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('sales.followups.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">{{ $followUp->exists ? 'Save' : 'Schedule' }}</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
