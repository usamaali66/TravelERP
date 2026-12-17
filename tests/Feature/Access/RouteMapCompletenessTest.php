<?php

use App\Http\Middleware\EnsurePermission;
use App\Support\PermissionMap;
use Illuminate\Routing\Route;
use Tests\Support\RouteProbe;

/*
| ROL-07 / SEC-01: every route is in config/permissions.php (or the always-allowed list)
| and every route behind sign-in runs the auth + permission stack.
*/

test('every application route is named', function () {
    $unnamed = collect(app('router')->getRoutes())
        ->filter(fn (Route $route) => str_starts_with((string) ($route->getAction('controller') ?? ''), 'App\\') && $route->getName() === null)
        ->map(fn (Route $route) => $route->uri())
        ->values()
        ->all();

    expect($unnamed)->toBe([]);
})->group('ROL-07');

test('every named route resolves in the permission map', function () {
    $unmapped = collect(RouteProbe::routes())
        ->reject(fn (Route $route) => PermissionMap::isMapped($route->getName()))
        ->map(fn (Route $route) => $route->getName())
        ->values()
        ->all();

    expect($unmapped)->toBe([], 'Add these routes to config/permissions.php: '.implode(', ', $unmapped));
})->group('ROL-07', 'SEC-01');

test('every route behind sign-in runs auth and the permission gate', function () {
    $unguarded = collect(RouteProbe::guardedRoutes())
        ->reject(function (Route $route) {
            $middleware = $route->gatherMiddleware();

            return in_array('auth', $middleware, true)
                && (in_array('app', $middleware, true) || in_array(EnsurePermission::class, $middleware, true));
        })
        ->map(fn (Route $route) => $route->getName())
        ->values()
        ->all();

    expect($unguarded)->toBe([]);
})->group('ROL-07', 'SEC-01');

test('the public inquiry API, the key-protected cron URLs, the login page and the company logo are the only routes open to guests', function () {
    $open = collect(RouteProbe::routes())
        ->reject(fn (Route $route) => in_array('auth', $route->gatherMiddleware(), true))
        ->map(fn (Route $route) => $route->getName())
        ->reject(fn (string $name) => str_starts_with($name, 'cron.'))
        ->sort()
        ->values()
        ->all();

    expect($open)->toBe(['api.public.inquiries.store', 'brand.logo', 'login', 'login.store']);
})->group('SEC-01');

test('an unmapped route name is denied by the permission map', function () {
    expect(PermissionMap::for('sales.something.unknown'))->toBeNull()
        ->and(PermissionMap::for(null))->toBeNull()
        ->and(PermissionMap::for('sales.bookings.index'))->toBe([['booking', 'view']])
        ->and(PermissionMap::for('sales.drafts.apply'))->toBe([['booking_draft', 'update'], ['booking', 'edit']])
        ->and(PermissionMap::for('profile.show'))->toBe(PermissionMap::ALWAYS);
})->group('ROL-07', 'ROL-08');

test('guests are sent to the login page by every guarded route', function () {
    foreach (RouteProbe::guardedRoutes() as $route) {
        if ($route->parameterNames() !== []) {
            continue;
        }

        $response = $this->call(RouteProbe::method($route), route($route->getName(), [], false));

        expect($response->isRedirect(route('login')))->toBeTrue("Guest reached [{$route->getName()}]");
    }
})->group('SEC-01');
