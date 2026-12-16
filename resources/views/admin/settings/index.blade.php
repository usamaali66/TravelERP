@extends('layouts.app')
@section('title', 'Settings')

@section('content')
    <x-page-header title="Settings" :crumbs="['Settings' => null]">
        @if (! $editing)
            @perm('setting', 'edit')
                <x-button icon="edit" :href="route('admin.settings.edit')">Edit settings</x-button>
            @endperm
        @endif
    </x-page-header>

    <div class="c-settings-layout">
        <nav class="glass-card c-settings-nav" aria-label="Setting groups" data-anim="slide-right">
            @foreach (array_keys($groups) as $group)
                <a href="#group-{{ \Illuminate\Support\Str::slug($group) }}" @if ($loop->first) aria-current="true" @endif>
                    <span>{{ $group }}</span>
                    <x-icon name="chevron-right" />
                </a>
            @endforeach
        </nav>

        @if ($editing)
            <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="stack">
                @csrf
                @method('PUT')
                @foreach ($groups as $group => $settings)
                    <x-card :title="$group" id="group-{{ \Illuminate\Support\Str::slug($group) }}">
                        <div class="c-form-grid">
                            @foreach ($settings as $setting)
                                @php($name = 'settings['.$setting['key'].']')
                                @switch(true)
                                    @case($setting['key'] === 'timezone')
                                        <x-form.select :name="$name" :label="$setting['label']" :options="$timezones" :value="$setting['value']" :required="true" :placeholder="false" />
                                        @break
                                    @case($setting['key'] === 'attendance_timezone')
                                        <x-form.select :name="$name" :label="$setting['label']" :options="$timezones" :value="$setting['value']" :required="true" :placeholder="false"
                                            hint="Shift times are entered in this time zone. A shift whose end is earlier than its start runs past midnight." />
                                        @break
                                    @case($setting['key'] === 'base_currency')
                                        <x-form.select :name="$name" :label="$setting['label']" :options="collect($currencies)->map(fn ($n, $c) => $c.' · '.$n)->all()" :value="$setting['value']" :required="true" :placeholder="false"
                                            hint="Sales, profit and reports are kept in this currency." />
                                        @break
                                    @case($setting['type'] === 'bool')
                                        <div class="span-full">
                                            <x-form.checkbox :name="$name" :label="$setting['label']" :checked="$setting['value'] === '1'" :switch="true"
                                                :hint="$setting['key'] === 'animations_enabled' ? 'Master switch. Users can also choose Reduce motion on their profile.' : ($setting['key'] === 'leave_requires_approval' ? 'When on, leave waits as Pending until a manager approves it.' : null)" />
                                        </div>
                                        @break
                                    @case($setting['type'] === 'image')
                                        <div class="span-full">
                                            <x-form.file :name="$name" :label="$setting['label']" accept=".png,.jpg,.jpeg,.webp,.svg" hint="PNG, JPG, WEBP or SVG · up to 1 MB. Shown in the sidebar, on the login page and on invoices, receipts and salary slips." />
                                            @if ($setting['value'] !== '')
                                                <div class="row mt">
                                                    <img src="{{ asset('storage/'.$setting['value']) }}" alt="Current logo" style="height:44px;border-radius:10px">
                                                    <x-form.checkbox name="remove_logo" label="Remove the current logo" />
                                                </div>
                                            @endif
                                        </div>
                                        @break
                                    @case($setting['type'] === 'text')
                                        <x-form.textarea :name="$name" :label="$setting['label']" :value="$setting['value']" :rows="$setting['key'] === 'invoice_terms' ? 14 : 4"
                                            :hint="$setting['key'] === 'invoice_terms' ? 'Start a line with ## to make it a heading. Every other line is a paragraph.' : null" />
                                        @break
                                    @case($setting['type'] === 'time')
                                        <x-form.date :name="$name" type="time" :label="$setting['label']" :value="$setting['value']" :required="true" hint="Company time zone." />
                                        @break
                                    @case($setting['type'] === 'int')
                                        <x-form.input :name="$name" type="number" :label="$setting['label']" :value="$setting['value']" :required="true" min="0" step="1" />
                                        @break
                                    @case($setting['type'] === 'decimal')
                                        <x-form.input :name="$name" type="number" :label="$setting['label']" :value="$setting['value']" :required="true" min="0" step="0.01" />
                                        @break
                                    @default
                                        <x-form.input :name="$name" :label="$setting['label']" :value="$setting['value']"
                                            :hint="match ($setting['key']) {
                                                'reminder_send_days' => 'Comma separated, for example 3,1',
                                                'upload_allowed_types' => 'Comma separated file extensions, for example jpg,png,pdf',
                                                'invoice_prefix' => 'The first booking is '.$setting['value'].'1. Changing it never renumbers old bookings.',
                                                default => null,
                                            }" />
                                @endswitch
                            @endforeach
                        </div>
                    </x-card>
                @endforeach

                <div class="glass-card sticky-actions">
                    <span class="muted">Changes take effect at once and are recorded in the audit trail.</span>
                    <div class="row">
                        <x-button variant="secondary" :href="route('admin.settings.index')">Cancel</x-button>
                        <x-button type="submit" icon="check">Save settings</x-button>
                    </div>
                </div>
            </form>
        @else
            <div class="stack">
                @foreach ($groups as $group => $settings)
                    <x-card :title="$group" id="group-{{ \Illuminate\Support\Str::slug($group) }}">
                        <dl class="c-details">
                            @foreach ($settings as $setting)
                                <div>
                                    <dt>{{ $setting['label'] }}</dt>
                                    <dd>
                                        @if ($setting['type'] === 'bool')
                                            <x-badge :status="$setting['value'] === '1' ? 'success' : 'neutral'" class="saved-check">{{ $setting['value'] === '1' ? 'On' : 'Off' }}</x-badge>
                                        @elseif ($setting['type'] === 'image')
                                            @if ($setting['value'] !== '')
                                                <img src="{{ asset('storage/'.$setting['value']) }}" alt="Company logo" style="height:40px;border-radius:10px">
                                            @else
                                                <span class="muted">Not uploaded (the plane mark is used here, the Your Flight Hub logo on printed documents)</span>
                                            @endif
                                        @else
                                            {{ $setting['value'] === '' ? '—' : str($setting['value'])->limit(220) }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </x-card>
                @endforeach
                @include('admin.settings.system')
            </div>
        @endif
    </div>
@endsection
