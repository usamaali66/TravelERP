<?php

use App\Exceptions\OperationNotAllowed;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\SendMissedReminders;
use App\Http\Middleware\SetTimezone;
use App\Http\Middleware\TrackPresence;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Every area file is loaded inside the same guarded group, so a new route
            // can never be reachable without auth + the permission gate.
            Route::middleware(['web', 'auth', 'app'])->group(function (): void {
                Route::prefix('sales')->name('sales.')->group(base_path('routes/sales.php'));
                Route::prefix('people')->name('people.')->group(base_path('routes/people.php'));
                Route::prefix('finance')->name('finance.')->group(base_path('routes/finance.php'));
                Route::prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['perm' => EnsurePermission::class]);

        // The stack every signed-in page goes through.
        $middleware->group('app', [
            TrackPresence::class,
            SetTimezone::class,
            EnsurePermission::class,
            SendMissedReminders::class,
        ]);

        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->redirectUsersTo(fn (): string => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Policy refusals (data scope, stage lock ...) look exactly like the gate refusal.
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if ($request->user() === null) {
                return null;
            }

            return OperationNotAllowed::respond($request);
        });
    })->create();
