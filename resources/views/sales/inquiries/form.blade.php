@extends('layouts.app')
@section('title', $inquiry->exists ? 'Edit inquiry' : 'Add inquiry')

@section('content')
    @php($new = ! $inquiry->exists)
    <x-page-header :title="$new ? 'Add inquiry' : 'Edit inquiry'"
        :crumbs="$new
            ? ['Inquiries' => route('sales.inquiries.index'), 'Add' => null]
            : ['Inquiries' => route('sales.inquiries.index'), $inquiry->name => route('sales.inquiries.show', $inquiry->id), 'Edit' => null]" />

    <x-card :subtitle="$new ? 'Add an enquiry that came by phone, WhatsApp, e-mail or walk-in.' : $inquiry->name.' · received '.fmt_datetime($inquiry->created_at)">
        <form method="POST" action="{{ $new ? route('sales.inquiries.store') : route('sales.inquiries.update', $inquiry->id) }}" class="c-form">
            @csrf
            @if (! $new)
                @method('PUT')
            @endif
            <div class="c-form-grid cols-3">
                <x-form.date name="inquiry_date" label="Date" :value="$inquiry->inquiry_date" :required="true" :max="company_today()->toDateString()" />
                <x-form.input name="name" label="Client name" :value="$inquiry->name" :required="true" maxlength="150" autocomplete="off" />
                <x-form.input name="phone" label="Mobile number" :value="$inquiry->phone" :required="$new" maxlength="40" autocomplete="off" placeholder="+44 7700 900123" />
                <x-form.input name="departure" label="Departure" :value="$inquiry->departure" :required="$new" maxlength="120" placeholder="London Heathrow (LHR)" />
                <x-form.input name="destination" label="Destination" :value="$inquiry->destination" :required="$new" maxlength="120" placeholder="Lagos (LOS)" />
                <x-form.input name="email" type="email" label="E-mail" :value="$inquiry->email" hint="Optional." autocomplete="off" />
                <x-form.date name="departure_date" label="Departure date" :value="$inquiry->departure_date" :required="$new" />
                <x-form.date name="return_date" label="Return date" :value="$inquiry->return_date" hint="Leave empty for one way." />
                <x-form.input name="passengers_count" type="number" label="Number of passengers" :value="$inquiry->passengers_count" min="1" max="99" step="1" />
                <x-form.select name="status" label="Inquiry stage" :options="\App\Enums\InquiryStatus::options()" :value="$inquiry->status" :required="true" :placeholder="false" />
                @if ($assignable->isNotEmpty())
                    <x-form.select name="assigned_to" label="Assigned to" :options="$assignable->all()" :value="$inquiry->assigned_to" placeholder="Unassigned" hint="The agent gets a notification." />
                @elseif (! $new)
                    <div class="c-field"><span>Assigned to</span><strong>{{ $inquiry->assignee?->name ?? 'Unassigned' }}</strong><small class="c-field-hint">Only team leaders and managers can assign.</small></div>
                @endif
                @if ($new)
                    <x-form.textarea name="message" label="Comments" :rows="4" :full="true" maxlength="5000" hint="Saved as the first note. Add more notes on the inquiry page." />
                @endif
            </div>
            <div class="c-form-footer">
                <span><b class="required-star">*</b> Required</span>
                <div class="row">
                    <x-button variant="secondary" :href="$new ? route('sales.inquiries.index') : route('sales.inquiries.show', $inquiry->id)">Cancel</x-button>
                    <x-button type="submit" icon="check">{{ $new ? 'Add inquiry' : 'Save inquiry' }}</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
