@extends('layouts.app')
@section('title', $leave->exists ? 'Edit leave' : 'Request leave')

@section('content')
    <x-page-header :title="$leave->exists ? 'Edit leave' : 'Request leave'" :crumbs="['Leaves' => route('people.leaves.index'), ($leave->exists ? 'Edit' : 'New') => null]" />

    <x-card subtitle="A single day uses the same date twice. The range must stay inside one calendar year.">
        <form method="POST" action="{{ $leave->exists ? route('people.leaves.update', $leave->id) : route('people.leaves.store') }}" class="c-form">
            @csrf
            @if ($leave->exists) @method('PUT') @endif
            <div class="c-form-grid">
                @if (! $leave->exists && $people->count() > 1)
                    <x-form.select name="user_id" label="Person" :options="$people->all()" :value="$leave->user_id" :required="true" :placeholder="false" />
                @endif
                <x-form.date name="from_date" label="From" :value="$leave->from_date" :required="true" />
                <x-form.date name="to_date" label="To" :value="$leave->to_date" :required="true" />
                <x-form.textarea name="reason" label="Reason" :value="$leave->reason" :rows="3" />
            </div>
            <div class="c-form-footer">
                <span>Planned days are used first, then emergency days, then unpaid.</span>
                <div class="row">
                    <x-button variant="secondary" :href="route('people.leaves.index')">Cancel</x-button>
                    <x-button type="submit" icon="check">{{ $leave->exists ? 'Save' : 'Book leave' }}</x-button>
                </div>
            </div>
        </form>
    </x-card>
@endsection
