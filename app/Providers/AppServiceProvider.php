<?php

namespace App\Providers;

use App\Services\Access\PermissionService;
use App\Services\Access\ScopeResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\CloudinaryDocumentStorage;
use App\Services\Documents\DocumentStorage;
use App\Services\Documents\LocalDocumentStorage;
use App\Services\Notifications\DiscordNotifier;
use App\Services\Notifications\LogDiscordNotifier;
use App\Services\Notifications\WebhookDiscordNotifier;
use App\Support\Settings;
use App\View\Composers\ShellComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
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
            $webhook = (string) config('yourflights.discord_webhook_url');

            return $webhook !== '' ? new WebhookDiscordNotifier($webhook) : new LogDiscordNotifier;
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
    }
}
