<?php

namespace App\Http\Controllers;

use App\Exceptions\OperationNotAllowed;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    protected function user(): User
    {
        $user = request()->user();

        if (! $user instanceof User) {
            throw new OperationNotAllowed;
        }

        return $user;
    }

    /**
     * Rows per page: ?per_page= (10/25/50/100) or the page_size setting.
     */
    protected function perPage(Request $request): int
    {
        $requested = (int) $request->query('per_page', 0);

        return in_array($requested, [10, 25, 50, 100], true) ? $requested : max(5, Settings::int('page_size', 25));
    }

    /**
     * Whitelisted sort column and direction from ?sort=&dir=.
     *
     * @param  list<string>  $allowed
     * @return array{0: string, 1: string}
     */
    protected function sorting(Request $request, array $allowed, string $default, string $direction = 'desc'): array
    {
        $sort = (string) $request->query('sort', $default);
        $dir = strtolower((string) $request->query('dir', $direction));

        return [
            in_array($sort, $allowed, true) ? $sort : $default,
            in_array($dir, ['asc', 'desc'], true) ? $dir : $direction,
        ];
    }

    /**
     * Redirect with the success pop-up.
     *
     * @param  array<string, mixed>  $parameters
     */
    protected function done(string $route, string $message, array $parameters = []): RedirectResponse
    {
        return redirect()->route($route, $parameters)->with('toast', ['type' => 'success', 'message' => $message]);
    }

    /**
     * Refuse an action with the standard pop-up (nothing is changed).
     */
    protected function deny(string $message = OperationNotAllowed::MESSAGE): never
    {
        throw new OperationNotAllowed($message);
    }
}
