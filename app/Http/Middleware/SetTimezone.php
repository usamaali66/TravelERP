<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the company time zone with every view (dates are stored in UTC and shown in this zone)
 * and sends users who must change their password to the change-password screen.
 */
class SetTimezone
{
    public function handle(Request $request, Closure $next): Response
    {
        View::share('companyTimezone', Settings::timezone());

        $user = $request->user();
        if ($user instanceof User && $user->must_change_password && ! $request->routeIs('password.*', 'logout')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Change your password to continue.'], 403);
            }

            return redirect()->route('password.edit');
        }

        return $next($request);
    }
}
