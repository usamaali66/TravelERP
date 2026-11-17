<?php

use App\Enums\DataScope;
use App\Models\User;
use App\Services\Access\PermissionService;
use App\Services\Access\ScopeResolver;

/*
| ROL-02: data scope (own / team / all), including nested teams.
*/

test('own scope reaches only the user', function () {
    $agent = userWithRole('agent');

    expect(app(ScopeResolver::class)->userIds($agent, 'booking'))->toBe([$agent->id]);
})->group('ROL-02');

test('team scope reaches the user and everyone below them, however deep', function () {
    $manager = userWithRole('team-leader');
    $leader = User::factory()->reportsTo($manager)->create();
    $agent = User::factory()->reportsTo($leader)->create();
    $junior = User::factory()->reportsTo($agent)->create();
    $outsider = userWithRole('agent');

    $ids = app(ScopeResolver::class)->userIds($manager, 'booking');

    expect($ids)->toEqualCanonicalizing([$manager->id, $leader->id, $agent->id, $junior->id])
        ->and($ids)->not->toContain($outsider->id);
})->group('ROL-02', 'ROL-03');

test('all scope is unrestricted', function () {
    expect(app(ScopeResolver::class)->userIds(userWithRole('team-manager'), 'booking'))->toBeNull()
        ->and(app(ScopeResolver::class)->userIds(creator(), 'booking'))->toBeNull();
})->group('ROL-02');

test('a reporting loop does not hang the resolver', function () {
    $first = userWithRole('team-leader');
    $second = User::factory()->reportsTo($first)->create();
    $first->forceFill(['reports_to_id' => $second->id])->save();

    expect(app(ScopeResolver::class)->teamIds($first))->toEqualCanonicalizing([$first->id, $second->id]);
})->group('ROL-02');

test('covers answers whether a record owner is inside the scope', function () {
    $leader = userWithRole('team-leader');
    $member = User::factory()->reportsTo($leader)->create();
    $outsider = userWithRole('agent');
    $resolver = app(ScopeResolver::class);

    expect($resolver->covers($leader, 'booking', $member->id))->toBeTrue()
        ->and($resolver->covers($leader, 'booking', $outsider->id))->toBeFalse()
        ->and($resolver->covers($leader, 'booking', null))->toBeFalse()
        ->and($resolver->covers($member, 'booking', $leader->id))->toBeFalse()
        ->and($resolver->covers(creator(), 'booking', $outsider->id))->toBeTrue();
})->group('ROL-02');

test('the scope of a feature comes from the role grid', function () {
    $permissions = app(PermissionService::class);

    expect($permissions->scope(userWithRole('agent'), 'booking'))->toBe(DataScope::Own)
        ->and($permissions->scope(userWithRole('team-leader'), 'booking'))->toBe(DataScope::Team)
        ->and($permissions->scope(userWithRole('team-manager'), 'booking'))->toBe(DataScope::All)
        ->and($permissions->scope(creator(), 'booking'))->toBe(DataScope::All);
})->group('ROL-02');

test('the permission service normalizes the dependency rules', function () {
    $grid = app(PermissionService::class)->normalize([
        'booking' => ['update' => '1'],
        'customer' => ['delete' => 'on', 'scope' => 'team'],
        'performance' => ['create' => '1', 'delete' => '1'],
        'exchange_rate' => ['create' => '1', 'edit' => '1'],
        'not_a_feature' => ['view' => '1'],
    ]);

    expect($grid['booking'])->toBe(['view' => true, 'create' => false, 'edit' => true, 'update' => true, 'delete' => false, 'scope' => 'own'])
        ->and($grid['customer'])->toMatchArray(['view' => true, 'delete' => true, 'scope' => 'team'])
        // "performance" only uses View: unused switches are dropped and do not switch View on.
        ->and($grid['performance'])->toMatchArray(['view' => false, 'create' => false, 'delete' => false])
        // "exchange_rate" uses View and Create only.
        ->and($grid['exchange_rate'])->toMatchArray(['view' => true, 'create' => true, 'edit' => false])
        ->and($grid)->not->toHaveKey('not_a_feature');
})->group('ROL-01', 'ROL-06');

test('an inactive user or a user without a role is allowed nothing', function () {
    $permissions = app(PermissionService::class);
    $inactive = User::factory()->role('creator')->inactive()->create();

    expect($permissions->allows($inactive, 'booking', 'view'))->toBeFalse()
        ->and($permissions->allows(null, 'booking', 'view'))->toBeFalse()
        ->and($permissions->allows(creator(), 'booking', 'delete'))->toBeTrue()
        // Even the Creator cannot use a switch the module does not have.
        ->and($permissions->allows(creator(), 'attendance', 'delete'))->toBeFalse();
})->group('ROL-01');
