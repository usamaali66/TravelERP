@extends('layouts.app')
@section('title', $user->name)

@section('content')
    <x-page-header :title="$user->name" :crumbs="['Users' => route('people.users.index'), $user->name => null]">
        @perm('user', 'update')
            @if (! auth()->user()->is($user))
                <form method="POST" action="{{ route('people.users.toggle', $user->id) }}">
                    @csrf
                    <x-button type="submit" variant="secondary" :icon="$user->is_active ? 'power' : 'check'">{{ $user->is_active ? 'Deactivate' : 'Activate' }}</x-button>
                </form>
            @endif
            {{-- Reset password is switched off for now: the Creator changes a password on the Edit screen.
            <x-button variant="secondary" icon="key" data-dialog-open="#reset-password">Reset password</x-button> --}}
        @endperm
        @perm('user', 'edit')
            <x-button icon="edit" :href="route('people.users.edit', $user->id)">Edit</x-button>
        @endperm
        @perm('user', 'delete')
            @if (! $deleteBlocker)
                <x-button variant="danger" icon="trash" :href="route('people.users.delete', $user->id)">Delete</x-button>
            @endif
        @endperm
    </x-page-header>

    <div class="grid-side" data-tabs-scope>
        <x-card>
            <x-tabs :tabs="[
                'tab-overview' => 'Overview',
                'tab-permissions' => 'Effective permissions',
                'tab-history' => ['label' => 'History', 'count' => $history->count()],
                'tab-logins' => 'Sign-ins',
            ]" />

            <section class="tab-panel" id="tab-overview" role="tabpanel" aria-labelledby="tab-tab-overview">
                <h3>Work</h3>
                <dl class="c-details">
                    <div><dt>Department</dt><dd>{{ $user->department?->name ?? '—' }}</dd></div>
                    <div><dt>Designation</dt><dd>{{ $user->designation?->name ?? '—' }}</dd></div>
                    <div><dt>Manager</dt><dd>{{ $user->manager?->name ?? '—' }}</dd></div>
                    <div><dt>Joining date</dt><dd>{{ fmt_date($user->joining_date) }}</dd></div>
                    <div><dt>Vehicle</dt><dd>{{ $user->vehicle ?: '—' }}</dd></div>
                    <div><dt>Discord user</dt><dd>{{ $user->discord_user ?: '—' }}</dd></div>
                </dl>
                <h3>Personal</h3>
                <dl class="c-details">
                    <div><dt>Original name</dt><dd>{{ $user->legal_name ?: '—' }}</dd></div>
                    <div><dt>ID number</dt><dd>{{ $user->id_number ?: '—' }}</dd></div>
                    <div><dt>Phone</dt><dd>{{ $user->phone ?: '—' }}</dd></div>
                    <div><dt>Current address</dt><dd>{{ $user->address_current ?: '—' }}</dd></div>
                    <div><dt>Permanent address</dt><dd>{{ $user->address_permanent ?: '—' }}</dd></div>
                    <div><dt>Degrees</dt><dd>{{ $user->degrees ?: '—' }}</dd></div>
                    <div><dt>Emergency contact</dt><dd>{{ trim($user->emergency_contact_name.' '.$user->emergency_contact_phone) ?: '—' }}</dd></div>
                </dl>
                <h3>Pay and time</h3>
                <dl class="c-details">
                    <div><dt>Basic salary</dt><dd>{{ money($user->basic_salary, 'PKR', 0) }}</dd></div>
                    <div><dt>Security amount (monthly)</dt><dd>{{ money($user->security_amount, 'PKR', 0) }}</dd></div>
                    <div><dt>Security deposit balance</dt><dd>{{ money($user->securityDeposit?->balance ?? 0, 'PKR', 0) }}</dd></div>
                    <div><dt>Holiday days per year</dt><dd>{{ $user->holiday_days }}</dd></div>
                    <div><dt>Shift</dt><dd>{{ fmt_time($user->shift_start) }} – {{ fmt_time($user->shift_end) }}</dd></div>
                </dl>
                @if ($user->reports->isNotEmpty())
                    <h3>Team ({{ $user->reports->count() }})</h3>
                    <div class="row mt">
                        @foreach ($user->reports as $report)
                            <a class="secondary-button btn-sm" href="{{ route('people.users.show', $report->id) }}">{{ $report->name }} · {{ $report->role?->name }}</a>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="tab-panel" id="tab-permissions" role="tabpanel" aria-labelledby="tab-tab-permissions" hidden>
                <p class="c-section-copy">Read-only: what the role <strong>{{ $user->role?->name }}</strong> allows, and whose records it reaches. Change it on the Role screen.</p>
                <div class="table-scroll">
                    <table class="perm-grid is-readonly">
                        <thead>
                            <tr>
                                <th scope="col">Module</th>
                                @foreach ($switches as $switch)
                                    <th scope="col">{{ $switch->label() }}</th>
                                @endforeach
                                <th scope="col">Data scope</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($features as $group => $rows)
                                <tr class="perm-group"><th colspan="{{ count($switches) + 2 }}" scope="colgroup">{{ $group }}</th></tr>
                                @foreach ($rows as $row)
                                    <tr>
                                        <th scope="row">{{ $row['label'] }}</th>
                                        @foreach ($switches as $switch)
                                            @php($state = $row['switches'][$switch->value])
                                            <td>
                                                @if ($state === null)
                                                    <span class="muted" title="Not used by this module">–</span>
                                                @elseif ($state)
                                                    <span class="perm-yes" title="Allowed"><x-icon name="check" /><span class="sr-only">Allowed</span></span>
                                                @else
                                                    <span class="perm-no" title="Not allowed"><x-icon name="x" /><span class="sr-only">Not allowed</span></span>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td><x-badge :status="$row['scope']->value === 'all' ? 'info' : ($row['scope']->value === 'team' ? 'warning' : 'neutral')">{{ $row['scope']->label() }}</x-badge></td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="tab-panel" id="tab-history" role="tabpanel" aria-labelledby="tab-tab-history" hidden>
                @include('partials.audit-timeline', ['entries' => $history, 'empty' => 'No changes recorded for this profile yet.'])
            </section>

            <section class="tab-panel" id="tab-logins" role="tabpanel" aria-labelledby="tab-tab-logins" hidden>
                <x-table :rows="$logins" empty="No sign-ins recorded yet" minWidth="480">
                    <x-slot:head><x-th>When</x-th><x-th>Device</x-th><x-th>IP address</x-th></x-slot:head>
                    @foreach ($logins as $login)
                        <tr><td>{{ fmt_datetime($login->logged_in_at) }}</td><td>{{ $login->device ?? 'Unknown device' }}</td><td class="muted">{{ $login->ip }}</td></tr>
                    @endforeach
                </x-table>
            </section>
        </x-card>

        <x-card anim="slide-left">
            <div style="text-align: center">
                <span class="c-avatar large" style="margin: 0 auto 12px">
                    @if ($user->photo_path)
                        <img alt="" src="{{ route('profile.photo', $user->id) }}">
                    @else
                        {{ $user->initials() }}
                    @endif
                </span>
                <h2>{{ $user->name }}</h2>
                <p class="muted">{{ $user->email }}</p>
                <p class="row mt" style="justify-content: center">
                    <x-badge status="info">{{ $user->role?->name ?? 'No role' }}</x-badge>
                    <x-badge :status="$user->is_active ? 'success' : 'neutral'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-badge>
                </p>
                <p class="row mt muted" style="justify-content: center">
                    <span @class(['online-dot', 'is-online' => $user->isOnline()])></span>
                    {{ $user->isOnline() ? 'Online now' : ($user->last_seen_at ? 'Last seen '.$user->last_seen_at->diffForHumans() : 'Never signed in') }}
                </p>
                {{-- @if ($user->must_change_password)
                    <p class="mt"><x-badge status="warning">Must change password at next sign-in</x-badge></p>
                @endif --}}
            </div>
            @if ($deleteBlocker)
                <div class="alert alert-info mt"><x-icon name="info" /><span>{{ $deleteBlocker }}</span></div>
            @endif
        </x-card>
    </div>

    {{-- Reset password dialog, switched off for now.
    @perm('user', 'update')
        <x-modal id="reset-password" title="Reset password">
            <p>Set a new password for {{ $user->name }}. They must change it at their next sign-in. Passwords are never shown again.</p>
            <form method="POST" action="{{ route('people.users.password', $user->id) }}" class="c-form" id="reset-password-form">
                @csrf
                <div class="c-form-grid">
                    <x-form.input name="password" type="password" label="New password" :required="true" minlength="10" autocomplete="new-password" id="reset-password-new" />
                    <x-form.input name="password_confirmation" type="password" label="Repeat new password" :required="true" minlength="10" autocomplete="new-password" id="reset-password-repeat" />
                </div>
                <div class="c-form-footer">
                    <x-button variant="secondary" data-dialog-close>Cancel</x-button>
                    <x-button type="submit" icon="key">Reset password</x-button>
                </div>
            </form>
        </x-modal>
        @if ($errors->has('password'))
            @push('scripts')
                <script>document.getElementById('reset-password').showModal();</script>
            @endpush
        @endif
    @endperm --}}
@endsection
