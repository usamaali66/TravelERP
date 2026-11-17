@extends('layouts.app')
@section('title', 'Update inquiry')

@section('content')
    <x-page-header title="Assign and update" :crumbs="['Inquiries' => route('sales.inquiries.index'), $inquiry->name => route('sales.inquiries.show', $inquiry->id), 'Update' => null]" />

    <x-card :subtitle="$inquiry->name.' · received '.fmt_datetime($inquiry->created_at)">
        <form method="POST" action="{{ route('sales.inquiries.update', $inquiry->id) }}" class="c-form">
            @csrf
            @method('PUT')
            <div class="c-form-grid">
                <x-form.select name="status" label="Status" :options="collect(\App\Enums\InquiryStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$inquiry->status" :required="true" :placeholder="false" />
                @if ($assignable->isNotEmpty())
                    <x-form.select name="assigned_to" label="Assigned to" :options="$assignable->all()" :value="$inquiry->assigned_to" placeholder="Unassigned" hint="The agent gets a notification." />
                @else
                    <div class="c-field"><span>Assigned to</span><strong>{{ $inquiry->assignee?->name ?? 'Unassigned' }}</strong><small class="c-field-hint">Only team leaders and managers can assign.</small></div>
                @endif
            </div>
            <div class="c-form-footer">
                <span>Changes are recorded in the audit trail.</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('sales.inquiries.show', $inquiry->id)">Cancel</x-button>
                    <x-button type="submit" icon="check">Save</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
