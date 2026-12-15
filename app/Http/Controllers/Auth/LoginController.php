<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Leave\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Five tries, then locked for one minute. */
    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 60;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AttendanceService $attendance,
    ) {}

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse|JsonResponse
    {
        $key = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ])->status(429);
        }

        $credentials = $request->only('email', 'password');
        $user = User::query()->where('email', $credentials['email'])->first();

        if ($user === null || ! $user->is_active || ! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            $this->audit->record('login_failed', $user, null, ['email' => $credentials['email']], label: $credentials['email']);

            throw ValidationException::withMessages([
                'email' => $user !== null && ! $user->is_active
                    ? 'This account is inactive. Ask your administrator.'
                    : 'These details do not match our records.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('last_activity', now()->timestamp);

        /** @var User $user */
        $user = Auth::user();
        $this->recordSignIn($request, $user);

        // Forced password change is switched off for now.
        // $target = $user->must_change_password ? route('password.edit') : route('dashboard');
        $target = route('dashboard');

        // The login page submits with fetch so the take-off animation can play before the redirect.
        if ($request->expectsJson()) {
            return response()->json(['redirect' => $target]);
        }

        return redirect()->to($target);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $this->attendance->checkOut($user);
            $this->audit->record('logout', $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function recordSignIn(Request $request, User $user): void
    {
        LoginHistory::query()->create([
            'user_id' => $user->id,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'device' => $this->deviceLabel((string) $request->userAgent()),
            'logged_in_at' => now(),
        ]);

        $this->attendance->checkIn($user);
        $this->audit->record('login', $user);
    }

    private function throttleKey(Request $request): string
    {
        return 'login|'.mb_strtolower((string) $request->input('email')).'|'.$request->ip();
    }

    /**
     * A short human label such as "Chrome on Windows".
     */
    private function deviceLabel(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };

        $system = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'Unknown device',
        };

        return $browser.' on '.$system;
    }
}
