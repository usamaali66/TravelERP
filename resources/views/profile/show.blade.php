@extends('layouts.app')
@section('title', 'Profile')

@section('content')
    <x-page-header title="Profile" :crumbs="['Profile' => null]" />

    <div class="grid-side profile-layout">
        <div class="stack">
            <x-card title="My details" subtitle="Role, salary and working details are changed by your administrator.">
                <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="c-form">
                    @csrf
                    @method('PUT')
                    <div class="c-form-grid">
                        <x-form.input name="phone" label="Phone" :value="$user->phone" autocomplete="tel" />
                        <x-form.input name="discord_user" label="Discord user" :value="$user->discord_user" hint="Name or ID used for flight reminders" />
                        <x-form.input name="address_current" label="Current address" :value="$user->address_current" :full="true" />
                        <x-form.input name="address_permanent" label="Permanent address" :value="$user->address_permanent" :full="true" />
                        <x-form.input name="emergency_contact_name" label="Emergency contact name" :value="$user->emergency_contact_name" />
                        <x-form.input name="emergency_contact_phone" label="Emergency contact phone" :value="$user->emergency_contact_phone" />
                        <x-form.file name="photo" label="Photo" accept=".jpg,.jpeg,.png,.webp" hint="JPG, PNG or WEBP · up to 2 MB" />
                        <div class="span-full">
                            <x-form.checkbox name="reduce_motion" label="Reduce motion" hint="Turns off the animations for your account. Simple fades stay." :checked="$user->reduce_motion" :switch="true" />
                        </div>
                    </div>
                    <div class="c-form-footer">
                        <span>Last updated {{ fmt_datetime($user->updated_at) }}</span>
                        <x-button type="submit" icon="check">Save profile</x-button>
                    </div>
                </form>
            </x-card>

            {{-- For now only the Creator changes passwords. --}}
            @if (auth()->user()->canSetPasswords())
            <x-card title="Change password" subtitle="At least 10 characters.">
                <form method="POST" action="{{ route('profile.password') }}" class="c-form">
                    @csrf
                    @method('PUT')
                    <div class="c-form-grid cols-3">
                        <x-form.input name="current_password" type="password" label="Current password" :required="true" autocomplete="current-password" />
                        <x-form.input name="password" type="password" label="New password" :required="true" autocomplete="new-password" minlength="10" />
                        <x-form.input name="password_confirmation" type="password" label="Repeat new password" :required="true" autocomplete="new-password" minlength="10" />
                    </div>
                    <div class="c-form-footer">
                        <span>You stay signed in on this device.</span>
                        <x-button type="submit" icon="lock">Change password</x-button>
                    </div>
                </form>
            </x-card>
            @endif

            <x-card title="Recent sign-ins" subtitle="Your last 10 sign-ins." :flush="true">
                <x-table :rows="$logins" empty="No sign-ins recorded yet" emptyText="Your sign-ins will be listed here." minWidth="520">
                    <x-slot:head>
                        <x-th>When</x-th>
                        <x-th>Device</x-th>
                        <x-th>IP address</x-th>
                    </x-slot:head>
                    @foreach ($logins as $login)
                        <tr>
                            <td>{{ fmt_datetime($login->logged_in_at) }}</td>
                            <td>{{ $login->device ?? 'Unknown device' }}</td>
                            <td class="muted">{{ $login->ip }}</td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        </div>

        <x-card anim="slide-left">
            <div class="profile-summary" style="text-align: center">
                <span class="c-avatar large" style="margin: 0 auto 12px">
                    @if ($user->photo_path)
                        <img alt="" src="{{ route('profile.photo', $user) }}">
                    @else
                        {{ $user->initials() }}
                    @endif
                </span>
                <h2>{{ $user->name }}</h2>
                <p class="muted">{{ $user->email }}</p>
                <p class="mt"><x-badge status="info">{{ $user->role?->name ?? 'No role' }}</x-badge></p>
            </div>
            <dl class="c-details" style="grid-template-columns: 1fr">
                <div><dt>Department</dt><dd>{{ $user->department?->name ?? '—' }}</dd></div>
                <div><dt>Designation</dt><dd>{{ $user->designation?->name ?? '—' }}</dd></div>
                <div><dt>Reports to</dt><dd>{{ $user->manager?->name ?? '—' }}</dd></div>
                <div><dt>Joined</dt><dd>{{ fmt_date($user->joining_date) }}</dd></div>
                <div><dt>Shift</dt><dd>{{ fmt_time($user->shift_start) }} – {{ fmt_time($user->shift_end) }}</dd></div>
            </dl>
        </x-card>
    </div>
@endsection
