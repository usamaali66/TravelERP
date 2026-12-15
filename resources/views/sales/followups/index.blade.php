@extends('layouts.app')
@section('title', 'Follow-up')

@section('content')
    <x-page-header title="Follow-up" :crumbs="['Follow-up' => null]">
        @perm('followup', 'create')
            <x-button icon="plus" :href="route('sales.followups.create')">Schedule a call</x-button>
        @endperm
    </x-page-header>

    <section class="glass-card mb" data-anim="fade-up">
        <div class="card-heading"><h2>Status</h2><span class="muted">Green counts calls completed in the last {{ setting('followup_green_days', 7) }} days</span></div>
        @include('partials.followup-tags', ['counts' => $counts, 'active' => $active, 'keep' => $agent ? ['agent' => $agent] : []])
    </section>

    <x-card :flush="true" class="c-resource">
        <x-filters :search="false" :reset="route('sales.followups.index')">
            @if ($active)<input type="hidden" name="status" value="{{ $active }}">@endif
            @if ($agents->isNotEmpty())
                <label class="c-filter"><span>Agent</span>
                    <select name="agent"><option value="">All agents</option>
                        @foreach ($agents as $id => $name)<option value="{{ $id }}" @selected($agent === $id)>{{ $name }}</option>@endforeach
                    </select>
                </label>
            @endif
            <label class="c-filter"><span>Call type</span>
                <select name="type"><option value="">All calls</option>
                    @foreach (\App\Enums\FollowUpType::cases() as $type)<option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>@endforeach
                </select>
            </label>
        </x-filters>
        @include('sales.followups.table', ['rows' => $rows])
    </x-card>
@endsection
