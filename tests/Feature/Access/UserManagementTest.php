<?php

use App\Models\Role;
use App\Models\User;
use App\Services\Access\PermissionService;
use App\Support\Settings;
use Illuminate\Support\Facades\Hash;

/*
| User management (5.6 and 14.1): add, edit, change role, activate/deactivate,
| reset password, delete protections, effective permissions.
*/

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validUserInput(array $overrides = []): array
{
    return [
        'name' => 'Sara Malik',
        'email' => 'sara.malik@example.test',
        'password' => 'a-long-password-1',
        'role_id' => roleId('agent'),
        'is_active' => '1',
        'basic_salary' => '52000',
        'security_amount' => '2000',
        'holiday_days' => '12',
        'shift_start' => '09:00',
        'shift_end' => '18:00',
        ...$overrides,
    ];
}

test('adding a user also creates the security deposit, holiday allowance and leave balances', function () {
    actingAsRole('creator');

    $this->post(route('people.users.store'), validUserInput())->assertSessionHasNoErrors()->assertRedirect();

    $user = User::query()->where('email', 'sara.malik@example.test')->firstOrFail();
    $year = (int) company_today()->year;

    expect(Hash::check('a-long-password-1', $user->password))->toBeTrue()
        ->and($user->password)->not->toBe('a-long-password-1');

    $this->assertDatabaseHas('security_deposits', ['user_id' => $user->id, 'balance' => 0]);
    $this->assertDatabaseHas('holiday_allowances', ['user_id' => $user->id, 'year' => $year, 'total_days' => 12, 'remaining_days' => 12]);
    $this->assertDatabaseHas('leave_balances', ['user_id' => $user->id, 'year' => $year, 'planned_total' => 6, 'emergency_total' => 6, 'planned_used' => 0]);
})->group('ROL-11', 'SEC-07', 'LVE-06');

test('leave balances follow the settings when a user is added', function () {
    actingAsRole('creator');
    Settings::set('leave_planned_days', 9);
    Settings::set('leave_emergency_days', 3);

    $this->post(route('people.users.store'), validUserInput())->assertSessionHasNoErrors();

    $this->assertDatabaseHas('leave_balances', [
        'user_id' => User::query()->where('email', 'sara.malik@example.test')->value('id'),
        'planned_total' => 9,
        'emergency_total' => 3,
    ]);
})->group('SEC-07');

test('the user form validates required and unique fields', function (array $input, string $field) {
    actingAsRole('creator');
    User::factory()->create(['name' => 'Taken Name', 'email' => 'taken@example.test']);

    $this->post(route('people.users.store'), validUserInput($input))->assertSessionHasErrors($field);
})->with([
    'name required' => [['name' => ''], 'name'],
    'name unique' => [['name' => 'Taken Name'], 'name'],
    'email unique' => [['email' => 'taken@example.test'], 'email'],
    'password min 10' => [['password' => 'short'], 'password'],
    'basic salary required' => [['basic_salary' => ''], 'basic_salary'],
    'negative salary' => [['basic_salary' => '-1'], 'basic_salary'],
    'shift end differs from start' => [['shift_start' => '18:00', 'shift_end' => '18:00'], 'shift_end'],
    'unknown role' => [['role_id' => 99999], 'role_id'],
])->group('ROL-11');

test('an overnight shift (end earlier than start) is allowed', function () {
    actingAsRole('creator');

    $this->post(route('people.users.store'), validUserInput(['shift_start' => '18:15', 'shift_end' => '03:00']))->assertSessionHasNoErrors();

    expect(User::query()->where('email', validUserInput()['email'])->value('shift_end'))->toStartWith('03:00');
})->group('ROL-11', 'ATT-01');

test('editing a user saves the changes and can change the role', function () {
    actingAsRole('creator');
    $user = userWithRole('agent');

    $this->put(route('people.users.update', $user->id), validUserInput([
        'name' => $user->name,
        'email' => $user->email,
        'password' => '',
        'role_id' => roleId('team-leader'),
        'phone' => '+44 20 7946 0000',
        'version' => (string) $user->updated_at->timestamp,
    ]))->assertSessionHasNoErrors()->assertRedirect(route('people.users.show', $user->id));

    $fresh = $user->fresh();
    expect($fresh->role->slug)->toBe('team-leader')
        ->and($fresh->phone)->toBe('+44 20 7946 0000')
        ->and($fresh->password)->toBe($user->password);
})->group('ROL-11');

test('an edit is refused when the profile changed since the form was opened', function () {
    actingAsRole('creator');
    $user = userWithRole('agent');
    $staleVersion = (string) $user->updated_at->subMinute()->timestamp;

    $this->put(route('people.users.update', $user->id), validUserInput([
        'name' => 'Changed Name',
        'email' => $user->email,
        'password' => '',
        'version' => $staleVersion,
    ]))->assertSessionHasErrors(['version' => 'This profile was changed by someone else. Reload and try again.']);

    expect($user->fresh()->name)->toBe($user->name);
})->group('ROL-11');

test('only a creator can assign the creator role', function () {
    $manager = actingAsRole('team-manager');
    $manager->role->permissions()->where('feature_key', 'user')->update(['can_create' => true, 'can_edit' => true, 'can_update' => true]);
    app(PermissionService::class)->forget($manager->role_id);

    $this->get(route('people.users.create'))->assertOk()->assertDontSee('>Creator<', false);

    $this->post(route('people.users.store'), validUserInput(['role_id' => roleId('creator')]))
        ->assertSessionHasErrors(['role_id' => 'Only a Creator can assign the Creator role.']);

    $this->assertDatabaseMissing('users', ['email' => 'sara.malik@example.test']);
})->group('ROL-11', 'ROL-05');

test('a user cannot change their own role', function () {
    $creator = actingAsRole('creator');
    userWithRole('creator');

    $this->put(route('people.users.update', $creator->id), validUserInput([
        'name' => $creator->name,
        'email' => $creator->email,
        'password' => '',
        'role_id' => roleId('agent'),
    ]))->assertSessionHasErrors(['role_id' => 'You cannot change your own role.']);

    expect($creator->fresh()->isCreator())->toBeTrue();
})->group('ROL-11');

test('the last creator cannot be demoted, deactivated or deleted', function () {
    // The seeded Creator is the only one. The attempt comes from another admin who has every user switch.
    $only = creator();
    $admin = actingAsRole('team-manager');
    $admin->role->permissions()->where('feature_key', 'user')->update(['can_create' => true, 'can_edit' => true, 'can_update' => true, 'can_delete' => true, 'scope' => 'all']);
    app(PermissionService::class)->forget($admin->role_id);

    $this->put(route('people.users.update', $only->id), validUserInput([
        'name' => $only->name, 'email' => $only->email, 'password' => '', 'role_id' => roleId('agent'),
    ]))->assertSessionHasErrors(['role_id' => 'The last Creator cannot be demoted.']);

    $this->post(route('people.users.toggle', $only->id))->assertSessionHasErrors('is_active');

    $this->delete(route('people.users.destroy', $only->id))->assertRedirect(route('people.users.delete', $only->id));

    $fresh = $only->fresh();
    expect($fresh)->not->toBeNull()
        ->and($fresh->isCreator())->toBeTrue()
        ->and($fresh->is_active)->toBeTrue();
})->group('ROL-05', 'ROL-11');

test('a deactivated user cannot sign in but stays in the list', function () {
    actingAsRole('creator');
    $user = userWithRole('agent');

    $this->post(route('people.users.toggle', $user->id))->assertRedirect(route('people.users.show', $user->id));
    expect($user->fresh()->is_active)->toBeFalse();

    $this->get(route('people.users.index', ['status' => 'inactive']))->assertOk()->assertSee($user->email);

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests'])
        ->assertSessionHasErrors(['email' => 'This account is inactive. Ask your administrator.']);
    $this->assertGuest();
})->group('ROL-11');

test('a user cannot deactivate themselves', function () {
    $creator = actingAsRole('creator');

    $this->post(route('people.users.toggle', $creator->id))->assertSessionHasErrors(['is_active' => 'You cannot deactivate yourself.']);

    expect($creator->fresh()->is_active)->toBeTrue();
})->group('ROL-11');

test('a password reset forces the user to change it at the next sign-in', function () {
    actingAsRole('creator');
    $user = userWithRole('agent');

    $this->post(route('people.users.password', $user->id), [
        'password' => 'reset-by-the-admin-1',
        'password_confirmation' => 'reset-by-the-admin-1',
    ])->assertRedirect(route('people.users.show', $user->id));

    expect($user->fresh()->must_change_password)->toBeTrue();

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'reset-by-the-admin-1'])
        ->assertRedirect(route('password.edit'));

    // Until the password is changed every page leads back to the change-password screen.
    $this->get(route('dashboard'))->assertRedirect(route('password.edit'));

    $this->put(route('password.update'), [
        'current_password' => 'reset-by-the-admin-1',
        'password' => 'my-own-new-password',
        'password_confirmation' => 'my-own-new-password',
    ])->assertRedirect(route('dashboard'));

    expect($user->fresh()->must_change_password)->toBeFalse();
    $this->get(route('profile.show'))->assertOk();
})->group('ROL-11')->skip('The forced password change is switched off for now; remove this line when it is switched back on.');

test('only the Creator sets another user\'s password, and nobody is made to change it', function () {
    $agent = userWithRole('agent');
    $agent->forceFill(['must_change_password' => true])->save(); // left over from an earlier reset

    $manager = actingAsRole('team-manager');
    $manager->role->permissions()->where('feature_key', 'user')->update(['can_edit' => true, 'can_update' => true, 'scope' => 'all']);
    app(PermissionService::class)->forget($manager->role_id);

    $input = validUserInput(['name' => $agent->name, 'email' => $agent->email, 'role_id' => $agent->role_id, 'password' => 'set-by-a-manager-1']);
    $this->get(route('people.users.edit', $agent->id))->assertOk()->assertDontSee('New password');
    $this->put(route('people.users.update', $agent->id), $input)->assertSessionHasErrors('password');
    $this->post(route('people.users.password', $agent->id), ['password' => 'set-by-a-manager-1', 'password_confirmation' => 'set-by-a-manager-1'])->assertForbidden();
    expect(Hash::check('password-for-tests', $agent->fresh()->password))->toBeTrue();

    actingAsRole('creator');
    $this->get(route('people.users.show', $agent->id))->assertOk()->assertDontSee('Reset password')->assertDontSee('Must change password');
    $this->get(route('people.users.edit', $agent->id))->assertOk()->assertSee('New password');
    $this->put(route('people.users.update', $agent->id), [...$input, 'password' => 'set-by-the-creator-1'])->assertSessionHasNoErrors();

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $agent->email, 'password' => 'set-by-the-creator-1'])->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertOk();
})->group('ROL-11');

test('deleting a user is a soft delete through the confirmation page', function () {
    actingAsRole('creator');
    $user = userWithRole('agent');

    $this->get(route('people.users.delete', $user->id))->assertOk()->assertSee('Delete '.$user->name.'?');
    $this->delete(route('people.users.destroy', $user->id))->assertRedirect(route('people.users.index'));

    $this->assertSoftDeleted('users', ['id' => $user->id]);

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests'])->assertSessionHasErrors('email');
})->group('ROL-11');

test('the first admin and your own account cannot be deleted', function () {
    $first = creator();
    $second = actingAsRole('creator');

    expect($first->id)->toBe((int) User::query()->min('id'));

    $this->get(route('people.users.delete', $first->id))->assertOk()->assertSee('The first admin cannot be deleted.');
    $this->delete(route('people.users.destroy', $first->id))->assertRedirect(route('people.users.delete', $first->id));
    $this->delete(route('people.users.destroy', $second->id))->assertRedirect(route('people.users.delete', $second->id));

    $this->assertNotSoftDeleted('users', ['id' => $first->id]);
    $this->assertNotSoftDeleted('users', ['id' => $second->id]);
})->group('ROL-05');

test('the user detail shows the effective permissions of the role', function () {
    actingAsRole('creator');
    $user = userWithRole('read-only');

    $this->get(route('people.users.show', $user->id))
        ->assertOk()
        ->assertSee('Effective permissions')
        ->assertSee('Read-only staff')
        ->assertSee('Bookings');
})->group('ROL-11');

test('a team leader only sees users in their own team', function () {
    $leader = actingAsRole('team-leader');
    $member = User::factory()->reportsTo($leader)->create();
    $nested = User::factory()->reportsTo($member)->create();
    $outsider = userWithRole('agent');

    $this->get(route('people.users.index'))
        ->assertOk()
        ->assertSee($member->email)
        ->assertSee($nested->email)
        ->assertDontSee($outsider->email);

    $this->get(route('people.users.show', $member->id))->assertOk();
    $this->assertDenied($this->get(route('people.users.show', $outsider->id)));
})->group('ROL-02', 'ROL-03', 'SEC-08');

test('the user list can be searched and filtered', function () {
    actingAsRole('creator');
    $leader = userWithRole('team-leader', ['name' => 'Bilal Leader']);
    $agent = userWithRole('agent', ['name' => 'Ayesha Agent']);

    $this->get(route('people.users.index', ['q' => 'Bilal']))->assertSee($leader->email)->assertDontSee($agent->email);
    $this->get(route('people.users.index', ['role' => roleId('agent')]))->assertSee($agent->email)->assertDontSee($leader->email);
})->group('ROL-11');

test('a person cannot report to someone in their own team', function () {
    actingAsRole('creator');
    $leader = userWithRole('team-leader');
    $member = User::factory()->reportsTo($leader)->create();

    $this->put(route('people.users.update', $leader->id), validUserInput([
        'name' => $leader->name, 'email' => $leader->email, 'password' => '',
        'role_id' => $leader->role_id, 'reports_to_id' => $member->id,
    ]))->assertSessionHasErrors('reports_to_id');
})->group('ROL-03');
