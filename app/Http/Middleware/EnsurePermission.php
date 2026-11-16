<?php

namespace App\Http\Middleware;

use App\Exceptions\OperationNotAllowed;
use App\Support\PermissionMap;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gate (layer 1 of 3). Runs on every authenticated route: reads the route name, finds the
 * [feature, switch] it needs in config/permissions.php and checks the user's role.
 * A route that is not in the map is denied, so nothing relies on a check inside a controller.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $requirements = PermissionMap::for($request->route()?->getName());

        if ($user === null || $requirements === null) {
            throw new OperationNotAllowed;
        }

        if ($requirements === PermissionMap::ALWAYS) {
            return $next($request);
        }

        foreach ($requirements as [$feature, $switch]) {
            if (! $user->canDo($feature, $switch)) {
                throw new OperationNotAllowed;
            }
        }

        return $next($request);
    }
}
