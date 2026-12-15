@extends('layouts.app')
@section('title', $user->exists ? 'Edit user' : 'Add user')

@section('content')
    <x-page-header :title="$user->exists ? 'Edit user' : 'Add user'"
        :crumbs="['Users' => route('people.users.index'), ($user->exists ? $user->name : 'Add') => null]" />

    <form method="POST" action="{{ $user->exists ? route('people.users.update', $user->id) : route('people.users.store') }}" enctype="multipart/form-data" class="c-form" style="margin-top:0">
        @csrf
        @if ($user->exists)
            @method('PUT')
            {{-- Optimistic lock: refused if the profile changed since this form was opened. --}}
            <input type="hidden" name="version" value="{{ old('version', $user->updated_at?->timestamp) }}">
        @endif

        @error('version')
            <div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ $message }}</span></div>
        @enderror

        <x-card title="Login" subtitle="Name and e-mail must be unique. Passwords are stored hashed and are never shown.">
            <div class="c-form-grid">
                <x-form.input name="name" label="Name" :value="$user->name" :required="true" maxlength="120" autocomplete="off" />
                <x-form.input name="email" type="email" label="E-mail" :value="$user->email" :required="true" autocomplete="off" />
                @if (! $user->exists || auth()->user()->canSetPasswords())
                <x-form.input name="password" type="password" :label="$user->exists ? 'New password' : 'Password'" :required="! $user->exists" minlength="10" autocomplete="new-password"
                    :hint="$user->exists ? 'Leave empty to keep the current password.' : 'At least 10 characters.'" />
                @endif
                <x-form.select name="role_id" label="Role" :options="$roles" :value="$user->role_id" :required="true" :disabled="$isSelf"
                    :hint="$isSelf ? 'You cannot change your own role.' : null" />
                @if ($isSelf)
                    <input type="hidden" name="role_id" value="{{ $user->role_id }}">
                @endif
                @if (! $isSelf)
                    <div class="span-full">
                        <x-form.checkbox name="is_active" label="Active" hint="An inactive user cannot sign in but stays in history and reports." :checked="$user->exists ? $user->is_active : true" :switch="true" />
                    </div>
                @endif
            </div>
        </x-card>

        <x-card title="Work">
            <div class="c-form-grid">
                <x-form.select name="department_id" label="Department" :options="$departments" :value="$user->department_id" placeholder="No department" />
                <x-form.select name="designation_id" label="Designation" :options="$designations" :value="$user->designation_id" placeholder="No designation" />
                <x-form.select name="reports_to_id" label="Manager" :options="$managers" :value="$user->reports_to_id" placeholder="No manager" hint="Puts this person in a Team Manager's (or Team Leader's) team. The manager sees their bookings, inquiries, salary, leaves and fines, and can add their fines, leaves and targets." />
                <x-form.date name="joining_date" label="Joining date" :value="$user->joining_date" />
                <x-form.input name="vehicle" label="Vehicle" :value="$user->vehicle" maxlength="120" />
                <x-form.input name="discord_user" label="Discord user" :value="$user->discord_user" hint="Name or ID, used for flight reminders." maxlength="120" />
                <x-form.file name="photo" label="Photo" accept=".jpg,.jpeg,.png,.webp" hint="JPG, PNG or WEBP · up to 2 MB" />
            </div>
        </x-card>

        <x-card title="Personal">
            <div class="c-form-grid">
                <x-form.input name="legal_name" label="Original name" :value="$user->legal_name" maxlength="150" hint="Printed on the salary slip. Leave empty if it is the same as the name above." />
                <x-form.input name="id_number" label="ID number" :value="$user->id_number" maxlength="60" />
                <x-form.input name="phone" label="Phone" :value="$user->phone" maxlength="40" />
                <x-form.input name="address_current" label="Current address" :value="$user->address_current" :full="true" />
                <x-form.input name="address_permanent" label="Permanent address" :value="$user->address_permanent" :full="true" />
                <x-form.input name="degrees" label="Degrees" :value="$user->degrees" :full="true" />
                <x-form.input name="emergency_contact_name" label="Emergency contact name" :value="$user->emergency_contact_name" />
                <x-form.input name="emergency_contact_phone" label="Emergency contact phone" :value="$user->emergency_contact_phone" />
            </div>
        </x-card>

        <x-card title="Pay and time" subtitle="Salary is in PKR and is set per person. There is no default salary.">
            <div class="c-form-grid cols-3">
                <x-form.money name="basic_salary" label="Basic salary" currency="PKR" :value="$user->basic_salary" :required="true" />
                <x-form.money name="security_amount" label="Security amount" currency="PKR" :value="$user->security_amount ?? 0" hint="Monthly deposit withheld on each salary slip." />
                <x-form.input name="holiday_days" type="number" label="Holiday days per year" :value="$user->holiday_days ?? 0" min="0" max="365" step="1" />
                <x-form.date name="shift_start" type="time" label="Shift start" :value="$user->shift_start ?? '09:00'" :required="true" />
                <x-form.date name="shift_end" type="time" label="Shift end" :value="$user->shift_end ?? '18:00'" :required="true" :hint="'Attendance time ('.\App\Support\Settings::attendanceTimezone().'). Earlier than the start = overnight shift.'" />
            </div>
        </x-card>

        <div class="glass-card sticky-actions">
            <span class="muted"><b class="required-star">*</b> Required. Saving also creates the security-deposit account, holiday allowance and leave balances if they are missing.</span>
            <div class="row">
                <x-button variant="secondary" :href="$user->exists ? route('people.users.show', $user->id) : route('people.users.index')">Cancel</x-button>
                <x-button type="submit" icon="check">{{ $user->exists ? 'Save user' : 'Add user' }}</x-button>
            </div>
        </div>
    </form>
@endsection
