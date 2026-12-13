<?php

namespace App\Providers;

use App\Enums\DiscordChannel;
use App\Services\Access\PermissionService;
use App\Services\Access\ScopeResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\CloudinaryDocumentStorage;
use App\Services\Documents\DocumentStorage;
use App\Services\Documents\LocalDocumentStorage;
use App\Services\Notifications\DiscordNotifier;
use App\Services\Notifications\WebhookDiscordNotifier;
use App\Support\Settings;
use App\View\Composers\ShellComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Registered early so the route files (loaded while booting) can use Route::crud().
        $this->registerCrudRoutes();

        $this->app->singleton(PermissionService::class);
        $this->app->singleton(ScopeResolver::class);
        $this->app->singleton(AuditLogger::class);

        // Integrations sit behind interfaces and fall back safely when not configured (section 20).
        $this->app->singleton(DocumentStorage::class, function (): DocumentStorage {
            $useCloudinary = config('yourflights.document_disk') === 'cloudinary' && filled(config('yourflights.cloudinary_url'));

            return $useCloudinary
                ? new CloudinaryDocumentStorage((string) config('yourflights.cloudinary_url'))
                : new LocalDocumentStorage;
        });

        $this->app->singleton(DiscordNotifier::class, function (): DiscordNotifier {
            $fallback = config('yourflights.discord_webhook_url');
            $webhooks = (array) config('yourflights.discord_webhooks', []);

            // The single webhook of earlier versions still feeds flight reminders and the daily report.
            foreach ([DiscordChannel::FlightReminders, DiscordChannel::DailySalesReport] as $channel) {
                $webhooks[$channel->value] = filled($webhooks[$channel->value] ?? null) ? $webhooks[$channel->value] : $fallback;
            }

            return new WebhookDiscordNotifier($webhooks);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureSession();
        $this->configureRateLimits();

        Password::defaults(fn (): Password => Password::min(10));
        Paginator::defaultView('partials.pagination');

        // UI layer (convenience only): @perm('booking', 'create') ... @endperm
        Blade::if('perm', fn (string $feature, string $switch = 'view'): bool => (bool) auth()->user()?->canDo($feature, $switch));

        View::composer(['layouts.app'], ShellComposer::class);
    }

    /**
     * Route::crud('departments', DepartmentController::class): the standard List → Add → Edit → Delete
     * routes of a simple module, including the delete confirmation page. Route names end in
     * .index / .create / .store / .edit / .update / .delete / .destroy (and .export), which is what
     * config/permissions.php maps to the five switches.
     */
    private function registerCrudRoutes(): void
    {
        Route::macro('crud', function (string $uri, string $controller, array $options = []): void {
            $name = $options['name'] ?? $uri;
            $only = $options['only'] ?? ['index', 'create', 'store', 'edit', 'update', 'delete', 'destroy'];
            $has = fn (string $action): bool => in_array($action, $only, true);

            Route::prefix($uri)->name($name.'.')->controller($controller)->group(function () use ($has): void {
                if ($has('index')) {
                    Route::get('/', 'index')->name('index');
                }
                if ($has('export')) {
                    Route::get('export', 'export')->name('export');
                }
                if ($has('create')) {
                    Route::get('create', 'create')->name('create');
                }
                if ($has('store')) {
                    Route::post('/', 'store')->name('store');
                }
                if ($has('show')) {
                    Route::get('{id}', 'show')->whereNumber('id')->name('show');
                }
                if ($has('edit')) {
                    Route::get('{id}/edit', 'edit')->whereNumber('id')->name('edit');
                }
                if ($has('update')) {
                    Route::put('{id}', 'update')->whereNumber('id')->name('update');
                }
                if ($has('delete')) {
                    Route::get('{id}/delete', 'delete')->whereNumber('id')->name('delete');
                }
                if ($has('destroy')) {
                    Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
                }
            });
        });
    }

    /**
     * Session lifetime comes from the settings table (default 60 minutes).
     */
    private function configureSession(): void
    {
        try {
            config(['session.lifetime' => max(1, Settings::int('session_timeout_minutes', 60))]);
        } catch (Throwable) {
            // Database not ready (first install): keep the configured default.
        }
    }

    private function configureRateLimits(): void
    {
        // Five tries, then locked for one minute.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('inquiries', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));
        RateLimiter::for('cron', fn (Request $request): Limit => Limit::perMinute(20)->by((string) $request->ip()));
    }
}
