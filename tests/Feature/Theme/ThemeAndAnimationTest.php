<?php

use App\Support\Settings;
use Illuminate\Support\Facades\Route;

/*
| Theme (light blue and white) and the animation layer (section 4 acceptance).
*/

test('animations_enabled=false adds the anim-off class on the body', function () {
    actingAsRole('agent');

    $this->get(route('profile.show'))->assertOk()->assertDontSee('<body class="anim-off"', false);

    Settings::set('animations_enabled', false);

    $this->get(route('profile.show'))->assertOk()->assertSee('<body class="anim-off"', false);
})->group('THM-01', 'ANI-01');

test('a user who chose Reduce motion gets the anim-off class', function () {
    actingAsRole('agent', ['reduce_motion' => true]);

    $this->get(route('profile.show'))->assertOk()->assertSee('<body class="anim-off"', false);
})->group('ANI-01');

test('the login page respects the animations master switch', function () {
    Settings::set('animations_enabled', false);

    $this->get(route('login'))->assertOk()->assertSee('<body class="anim-off"', false);
})->group('ANI-01');

test('none of the template beige or yellow colours remain in the stylesheets', function () {
    $retired = json_decode((string) file_get_contents(base_path('tests/Fixtures/retired-template-colours.json')), true);
    expect($retired)->toBeArray()->not->toBeEmpty();

    $files = [
        ...glob(public_path('assets/template/assets/*.css')),
        public_path('assets/app/theme.css'),
        public_path('assets/app/app.css'),
        public_path('assets/app/animations.css'),
    ];
    expect(count($files))->toBeGreaterThanOrEqual(4);

    $found = [];
    foreach ($files as $file) {
        preg_match_all('/#([0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{4}|[0-9a-fA-F]{3})\b/', (string) file_get_contents($file), $matches);
        foreach (array_intersect(array_map('strtolower', $matches[1]), $retired) as $colour) {
            $found[] = basename($file).': #'.$colour;
        }
    }

    expect(array_values(array_unique($found)))->toBe([]);
})->group('THM-01');

test('the theme file defines every palette and motion token', function () {
    $theme = (string) file_get_contents(public_path('assets/app/theme.css'));

    foreach ([
        '--bg-from: #e8f1fc', '--bg-to: #f7fbff', '--surface-2: #f2f7fe', '--border: #dbe7f7', '--primary: #2f6fed',
        '--primary-600: #2559c9', '--primary-700: #1d479f', '--primary-100: #e1ecff', '--primary-50: #f1f6ff',
        '--sky: #5ab4ff', '--ink: #0f1f3d', '--ink-muted: #5b6b86', '--success: #16a34a', '--success-bg: #e6f6ec',
        '--warning: #f59e0b', '--warning-bg: #fff4dd', '--danger: #e5484d', '--danger-bg: #fdeaea',
        '--radius-card: 22px', '--radius-pill: 999px', '--dur-fast: 150ms', '--dur: 300ms', '--dur-slow: 600ms',
        '--ease: cubic-bezier(.22, 1, .36, 1)', '--ease-spring: cubic-bezier(.34, 1.56, .64, 1)',
    ] as $token) {
        expect($theme)->toContain($token);
    }
})->group('THM-01');

test('the animation layer honours reduced motion and ships the declarative api', function () {
    $css = (string) file_get_contents(public_path('assets/app/animations.css'));
    $js = (string) file_get_contents(public_path('assets/app/animations.js'));

    expect($css)->toContain('@media (prefers-reduced-motion: reduce)')
        ->and($css)->toContain('body.anim-off')
        ->and($css)->toContain('.anim-paused');

    foreach (['fade-up', 'fade-in', 'slide-left', 'slide-right', 'zoom-in', 'pop', 'draw', 'float', 'pulse', 'shake', 'fly-in'] as $name) {
        expect($css)->toContain('[data-anim="'.$name.'"]');
    }

    foreach (['data-anim-stagger', 'data-count-to', 'data-draw', 'data-parallax', 'IntersectionObserver', 'prefers-reduced-motion'] as $needle) {
        expect($js)->toContain($needle);
    }
})->group('ANI-01');

test('every asset is served locally with no cdn link', function () {
    actingAsRole('creator');

    foreach ([route('login'), route('profile.show'), route('dashboard')] as $url) {
        $html = $this->get($url)->getContent();

        preg_match_all('/(?:src|href)="(https?:)?\/\/([^"\/]+)/', (string) $html, $matches);
        $external = array_diff(array_unique($matches[2]), [parse_url(config('app.url'), PHP_URL_HOST), 'localhost']);

        expect(array_values($external))->toBe([], "External assets on {$url}");
    }
})->group('THM-01');

test('error pages use the travel scenes instead of raw exception pages', function () {
    Route::get('/__missing', fn () => abort(404))->middleware('web');

    $this->get('/definitely-not-a-page')
        ->assertNotFound()
        ->assertSee('This page took a different route')
        ->assertSee('sc-lost', false);

    foreach ([403 => 'sc-sign', 419 => 'sc-ticket', 500 => 'sc-turbulence', 503 => 'sc-flash'] as $code => $marker) {
        $html = view("errors.{$code}")->render();

        expect($html)->toContain((string) $code)->toContain($marker);
    }
})->group('ANI-13');

test('empty lists show the paper plane empty state', function () {
    actingAsRole('creator');

    $this->get(route('notifications.index'))->assertOk()->assertSee('sc-paper', false)->assertSee('No notifications');
})->group('ANI-13');

test('the dashboard shows the hero travel scene in place of the warehouse', function () {
    actingAsRole('creator');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('hero-airport', false)
        ->assertSee('sc-beacon', false)
        ->assertSee('sc-windsock', false)
        ->assertDontSee('warehouse.webp', false);
})->group('NAV-11');
