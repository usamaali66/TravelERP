<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\RolePermission;
use App\Services\Access\PermissionService;

/*
| The Role screen (5.5): grid of modules × switches, dependencies, Creator lock, delete rules.
*/

test('the role form shows one row per module with the five switches and a data scope', function () {
    actingAsRole('creator');

    $response = $this->get(route('people.roles.create'))->assertOk();

    foreach (config('yourflights.features') as [$label]) {
        $response->assertSee($label);
    }
    $response->assertSee('grid[booking][update]', false)
        ->assertSee('grid[booking][scope]', false)
        ->assertSee('data-perm-row-all', false)
        ->assertSee('data-perm-column="delete"', false);
})->group('ROL-06');

test('a creator can add a role and its grid is saved with dependencies applied', function () {
    actingAsRole('creator');

    $this->post(route('people.roles.store'), [
        'name' => 'Ticketing',
        'grid' => [
            // Update alone must also give Edit and View.
            'booking' => ['update' => '1', 'scope' => 'team'],
            // Delete alone must also give View.
            'supplier' => ['delete' => '1', 'scope' => 'all'],
            // "attendance" only uses View: Create is ignored.
            'attendance' => ['create' => '1'],
        ],
    ])->assertRedirect(route('people.roles.index'))->assertSessionHas('toast.message', 'Role added');

    $role = Role::query()->where('name', 'Ticketing')->firstOrFail();
    $booking = RolePermission::query()->where(['role_id' => $role->id, 'feature_key' => 'booking'])->firstOrFail();
    $supplier = RolePermission::query()->where(['role_id' => $role->id, 'feature_key' => 'supplier'])->firstOrFail();
    $attendance = RolePermission::query()->where(['role_id' => $role->id, 'feature_key' => 'attendance'])->firstOrFail();

    expect($booking->can_update)->toBeTrue()
        ->and($booking->can_edit)->toBeTrue()
        ->and($booking->can_view)->toBeTrue()
        ->and($booking->can_create)->toBeFalse()
        ->and($booking->scope)->toBe('team')
        ->and($supplier->can_delete)->toBeTrue()
        ->and($supplier->can_view)->toBeTrue()
        ->and($supplier->scope)->toBe('all')
        ->and($attendance->can_create)->toBeFalse()
        ->and($attendance->can_view)->toBeFalse();
})->group('ROL-01', 'ROL-06');

test('changing a role grid changes access on the next request', function () {
    $agent = userWithRole('agent');
    $creator = userWithRole('creator');

    $this->actingAs($agent);
    $this->assertDenied($this->get(route('people.departments.index')));

    $this->actingAs($creator);
    $grid = app(PermissionService::class)->grid($agent->role_id);
    $grid['department'] = ['view' => '1', 'scope' => 'own'];
    $this->put(route('people.roles.update', $agent->role_id), ['name' => 'Agent', 'grid' => $grid])
        ->assertRedirect(route('people.roles.index'));

    $this->flushSession();
    $this->actingAs($agent->fresh());
    $this->get(route('people.departments.index'))->assertOk();
})->group('ROL-12');

test('saving a role grid writes one audit entry with the old and new values', function () {
    $creator = actingAsRole('creator');
    $role = Role::query()->where('slug', 'read-only')->firstOrFail();
    $grid = app(PermissionService::class)->grid($role->id);
    $grid['booking']['create'] = '1';

    $this->put(route('people.roles.update', $role->id), ['name' => $role->name, 'grid' => $grid])->assertRedirect();

    $entry = AuditLog::query()->where('event', 'updated')->where('auditable_type', $role->getMorphClass())->latest('id')->firstOrFail();

    expect($entry->user_id)->toBe($creator->id)
        ->and($entry->old_values)->toHaveKey('booking')
        ->and($entry->old_values['booking'])->toBe('V·own')
        ->and($entry->new_values['booking'])->toBe('VC·own');
})->group('ROL-06', 'AUD-01');

test('the creator role cannot be edited', function () {
    actingAsRole('creator');
    $creatorRole = Role::query()->where('slug', Role::CREATOR)->firstOrFail();

    $this->get(route('people.roles.edit', $creatorRole->id))
        ->assertRedirect(route('people.roles.index'))
        ->assertSessionHas('toast.type', 'error');

    $this->put(route('people.roles.update', $creatorRole->id), ['name' => 'Renamed', 'grid' => []])
        ->assertRedirect(route('people.roles.index'))
        ->assertSessionHas('toast.type', 'error');

    expect($creatorRole->fresh()->name)->toBe('Creator')
        ->and(RolePermission::query()->where('role_id', $creatorRole->id)->where('can_view', false)->count())->toBe(0);
})->group('ROL-05');

test('the creator role cannot be deleted', function () {
    actingAsRole('creator');
    $creatorRole = Role::query()->where('slug', Role::CREATOR)->firstOrFail();

    $this->get(route('people.roles.delete', $creatorRole->id))->assertOk()->assertSee('cannot be edited or deleted');
    $this->delete(route('people.roles.destroy', $creatorRole->id))->assertRedirect(route('people.roles.delete', $creatorRole->id));

    $this->assertDatabaseHas('roles', ['id' => $creatorRole->id]);
})->group('ROL-05');

test('a role that still has users cannot be deleted', function () {
    actingAsRole('creator');
    $role = Role::query()->create(['name' => 'Interns', 'slug' => 'interns']);
    userWithRole('interns');
    userWithRole('interns');

    $this->get(route('people.roles.delete', $role->id))->assertOk()->assertSee('Move 2 users to another role first.');
    $this->delete(route('people.roles.destroy', $role->id))
        ->assertRedirect(route('people.roles.delete', $role->id))
        ->assertSessionHas('toast.message', 'Move 2 users to another role first.');

    $this->assertDatabaseHas('roles', ['id' => $role->id]);
})->group('ROL-10');

test('a role without users is deleted through the confirmation page', function () {
    actingAsRole('creator');
    $role = Role::query()->create(['name' => 'Temporary', 'slug' => 'temporary']);

    $this->get(route('people.roles.delete', $role->id))->assertOk()->assertSee('Delete Temporary?');
    $this->delete(route('people.roles.destroy', $role->id))->assertRedirect(route('people.roles.index'));

    $this->assertDatabaseMissing('roles', ['id' => $role->id]);
})->group('ROL-06');

test('a role name must be unique', function () {
    actingAsRole('creator');

    $this->post(route('people.roles.store'), ['name' => 'Agent', 'grid' => []])->assertSessionHasErrors('name');
})->group('ROL-06');
