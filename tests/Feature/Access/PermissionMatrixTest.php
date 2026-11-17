<?php

use App\Exceptions\OperationNotAllowed;
use Tests\Support\RouteProbe;

/*
| The permission matrix (section 25): for every route and every seeded role, the result must be
| exactly what that role's seeded grid says. Allowed = anything but the refusal; denied = the
| pop-up "You can't perform this operation" + redirect to the dashboard, with nothing changed.
|
| Generated from the route list, so a new route is covered the moment it is registered.
*/

dataset('seeded roles', ['creator', 'team-manager', 'team-leader', 'agent', 'read-only']);

test('every route answers each role exactly as its seeded grid says', function (string $role) {
    $user = userWithRole($role);
    $probe = new RouteProbe($user);
    $problems = [];

    foreach (RouteProbe::guardedRoutes() as $route) {
        $name = $route->getName();

        // Signing out is always allowed; it would end the session for the routes that follow.
        if ($name === 'logout') {
            continue;
        }

        $this->flushSession();
        $this->actingAs($user->fresh());

        $response = $this->call(RouteProbe::method($route), $probe->url($route));

        $denied = $response->isRedirect(route('dashboard'))
            && session('toast.message') === OperationNotAllowed::MESSAGE;
        $expected = RouteProbe::expected($user, $route);

        if ($expected && $denied) {
            $problems[] = "{$name}: expected ALLOWED, was denied";
        } elseif (! $expected && ! $denied) {
            $problems[] = "{$name}: expected DENIED, got HTTP {$response->getStatusCode()}";
        } elseif ($response->getStatusCode() >= 500) {
            $problems[] = "{$name}: HTTP {$response->getStatusCode()}";
        }
    }

    expect($problems)->toBe([], implode("\n", $problems));
})->with('seeded roles')->group('ROL-01', 'ROL-08', 'SEC-01');

test('an AJAX request that is denied gets JSON 403 with the pop-up message', function () {
    actingAsRole('agent');

    $this->getJson(route('people.roles.index'))
        ->assertForbidden()
        ->assertExactJson(['message' => "You can't perform this operation"]);
})->group('ROL-04');

test('a denied request changes nothing and is written to the audit trail', function () {
    $agent = actingAsRole('agent');

    $response = $this->post(route('people.departments.store'), ['name' => 'Hacked']);

    $this->assertDenied($response);
    $this->assertDatabaseMissing('departments', ['name' => 'Hacked']);
    $this->assertDatabaseHas('audit_logs', [
        'event' => 'access_denied',
        'user_id' => $agent->id,
        'auditable_label' => 'people.departments.store',
    ]);
})->group('ROL-04', 'AUD-01');

test('buttons the role cannot use are hidden, but hiding is not the protection', function () {
    actingAsRole('team-manager');

    // Team Manager has View on users but not Create / Delete.
    $this->get(route('people.users.index'))
        ->assertOk()
        ->assertDontSee('Add user')
        ->assertDontSee(route('people.users.create'), false);

    $this->assertDenied($this->get(route('people.users.create')));
})->group('ROL-09');

test('the sidebar only lists what the role may view', function () {
    actingAsRole('agent');

    $this->get(route('profile.show'))
        ->assertOk()
        ->assertDontSee('Audit trail')
        ->assertDontSee('Settings')
        ->assertDontSee(route('people.roles.index'), false);
})->group('ROL-09', 'NAV-01');
