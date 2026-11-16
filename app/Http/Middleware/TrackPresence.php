<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps users.last_seen_at fresh (written at most once per 30 seconds), signs out
 * deactivated users and enforces the idle timeout from settings.
 */
class TrackPresence
{
    private const WRITE_EVERY_SECONDS = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            if (! $user->is_active || $this->idleTooLong($request)) {
                return $this->signOut($request, $user->is_active
                    ? 'Your session expired. Please sign in again.'
                    : 'Your account is inactive.');
            }

            $request->session()->put('last_activity', now()->timestamp);

            if ($user->last_seen_at === null || $user->last_seen_at->lt(now()->subSeconds(self::WRITE_EVERY_SECONDS))) {
                // Direct query: presence is not worth an audit entry or an updated_at change.
                DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()]);
                $user->setRawAttributes([...$user->getAttributes(), 'last_seen_at' => now()->toDateTimeString()], true);
            }
        }

        return $next($request);
    }

    private function idleTooLong(Request $request): bool
    {
        $last = $request->session()->get('last_activity');
        $limit = max(1, Settings::int('session_timeout_minutes', 60)) * 60;

        return $last !== null && (now()->timestamp - (int) $last) > $limit;
    }

    private function signOut(Request $request, string $message): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401);
        }

        return redirect()->route('login')->with('toast', ['type' => 'error', 'message' => $message]);
    }
}
