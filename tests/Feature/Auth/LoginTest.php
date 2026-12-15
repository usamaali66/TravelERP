<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/*
| Sign-in, sign-out, throttle, idle timeout, login history, attendance that records itself.
*/

test('the login page renders the travel scene and has no registration link', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('auth-scene', false)
        ->assertSee('sc-plane', false)
        ->assertSee('There is no self-registration')
        ->assertDontSee('Register');
})->group('ANI-LOGIN', 'SEC-01');

test('a user signs in with a correct password and lands on the dashboard', function () {
    $user = userWithRole('agent');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
})->group('SEC-01');

test('the login form answers JSON with the redirect so the take-off animation can play', function () {
    $user = userWithRole('agent');

    $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests'])
        ->assertOk()
        ->assertExactJson(['redirect' => route('dashboard')]);
})->group('ANI-LOGIN');

test('a wrong password is refused and audited without storing the password', function () {
    $user = userWithRole('agent');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'not-the-password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    $entry = AuditLog::query()->where('event', 'login_failed')->latest('id')->firstOrFail();

    expect($entry->auditable_label)->toBe($user->email)
        ->and(json_encode($entry->new_values))->not->toContain('not-the-password');
})->group('AUD-01', 'AUD-04');

test('sign-in is locked for a minute after five failed tries', function () {
    $user = userWithRole('agent');

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    }

    // The sixth try is refused even with the correct password.
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests'])
        ->assertStatus(302)
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->travel(61)->seconds();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests'])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
})->group('SEC-10');

test('the session expires after the idle timeout from settings', function () {
    Settings::set('session_timeout_minutes', 15);
    $user = userWithRole('agent');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests']);
    $this->get(route('profile.show'))->assertOk();

    $this->travel(14)->minutes();
    $this->get(route('profile.show'))->assertOk();

    $this->travel(16)->minutes();
    $this->get(route('profile.show'))->assertRedirect(route('login'));
    $this->assertGuest();
})->group('SEC-10');

test('signing in writes the login history and the audit trail with the IP address', function () {
    $user = userWithRole('agent');

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36')
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests']);

    $history = LoginHistory::query()->where('user_id', $user->id)->firstOrFail();

    expect($history->ip)->toBe('203.0.113.9')
        ->and($history->device)->toBe('Chrome on Windows');

    $this->assertDatabaseHas('audit_logs', ['event' => 'login', 'user_id' => $user->id, 'ip_address' => '203.0.113.9']);
    $this->get(route('profile.show'))->assertOk()->assertSee('Chrome on Windows')->assertSee('203.0.113.9');
})->group('AUD-01', 'NAV-03');

test('the first sign-in of the day is the attendance check-in and marks lateness', function () {
    // 09:12 in Karachi is 04:12 UTC; the shift starts at 09:00.
    Carbon::setTestNow(Carbon::parse('2026-03-10 09:12:00', 'Asia/Karachi'));
    $user = userWithRole('agent');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests']);

    $attendance = Attendance::query()->where('user_id', $user->id)->firstOrFail();
    expect($attendance->date->toDateString())->toBe('2026-03-10')
        ->and($attendance->check_in)->toBe('09:12:00')
        ->and($attendance->is_late)->toBeTrue();

    // A later sign-in the same day changes nothing.
    $this->post(route('logout'));
    Carbon::setTestNow(Carbon::parse('2026-03-10 11:00:00', 'Asia/Karachi'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests']);

    expect(Attendance::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and($attendance->fresh()->check_in)->toBe('09:12:00');
})->group('ATT-01');

test('signing out sets the check-out once and marks leaving early', function () {
    // Keep the session alive across the working day so the sign-out reaches the controller.
    Settings::set('session_timeout_minutes', 1440);
    Carbon::setTestNow(Carbon::parse('2026-03-10 08:55:00', 'Asia/Karachi'));
    $user = userWithRole('agent');
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests']);

    Carbon::setTestNow(Carbon::parse('2026-03-10 17:40:00', 'Asia/Karachi'));
    $this->post(route('logout'))->assertRedirect(route('login'));

    $attendance = Attendance::query()->where('user_id', $user->id)->firstOrFail();
    expect($attendance->is_late)->toBeFalse()
        ->and($attendance->check_out)->toBe('17:40:00')
        ->and($attendance->left_early)->toBeTrue();

    // Signing out again later does not move the check-out.
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests']);
    Carbon::setTestNow(Carbon::parse('2026-03-10 19:00:00', 'Asia/Karachi'));
    $this->post(route('logout'));

    expect($attendance->fresh()->check_out)->toBe('17:40:00');
})->group('ATT-02');

test('the late grace minutes setting changes who is late without a code change', function () {
    Settings::set('late_grace_minutes', 15);
    Carbon::setTestNow(Carbon::parse('2026-03-10 09:12:00', 'Asia/Karachi'));
    $user = userWithRole('agent');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password-for-tests']);

    expect(Attendance::query()->where('user_id', $user->id)->firstOrFail()->is_late)->toBeFalse();
})->group('ATT-01', 'SET-01');

test('presence is stamped so the user shows as online', function () {
    $user = userWithRole('agent');
    expect($user->isOnline())->toBeFalse();

    $this->actingAs($user)->get(route('profile.show'))->assertOk();

    expect($user->fresh()->isOnline())->toBeTrue();

    $this->travel(3)->minutes();
    expect($user->fresh()->isOnline())->toBeFalse();
})->group('NAV-03');

test('a user can update their own profile without any feature switch, and only the Creator their password', function () {
    $user = actingAsRole('read-only');

    $this->put(route('profile.update'), ['phone' => '0300 1234567', 'reduce_motion' => '1'])
        ->assertRedirect(route('profile.show'))
        ->assertSessionHas('toast.message', 'Profile updated');

    $change = ['current_password' => 'password-for-tests', 'password' => 'a-brand-new-password', 'password_confirmation' => 'a-brand-new-password'];
    $this->get(route('profile.show'))->assertOk()->assertDontSee('Change password');
    $this->put(route('profile.password'), $change)->assertForbidden();
    $this->put(route('password.update'), $change)->assertForbidden();
    expect(Hash::check('password-for-tests', $user->fresh()->password))->toBeTrue();

    $creator = actingAsRole('creator');
    $this->get(route('profile.show'))->assertOk()->assertSee('Change password');
    $this->put(route('profile.password'), $change)->assertRedirect(route('profile.show'));

    $fresh = $user->fresh();
    expect($fresh->phone)->toBe('0300 1234567')
        ->and($fresh->reduce_motion)->toBeTrue()
        ->and(Hash::check('a-brand-new-password', $creator->fresh()->password))->toBeTrue();
})->group('NAV-03');

test('changing the password needs the correct current password', function () {
    actingAsRole('creator');

    $this->put(route('profile.password'), [
        'current_password' => 'wrong-current-password',
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ])->assertSessionHasErrors('current_password');
})->group('NAV-03');
