<?php

namespace App\Exceptions;

use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Thrown whenever a user tries something their role or data scope does not allow.
 *
 * Result (ROL-04): nothing is changed, the pop-up "You can't perform this operation" is shown
 * and the user lands on the dashboard. AJAX requests get JSON 403 with the same message.
 */
class OperationNotAllowed extends RuntimeException
{
    public const MESSAGE = "You can't perform this operation";

    public function __construct(string $message = self::MESSAGE, private readonly bool $audit = true)
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return self::respond($request, $this->getMessage(), $this->audit);
    }

    public static function respond(Request $request, string $message = self::MESSAGE, bool $audit = true): JsonResponse|RedirectResponse
    {
        if ($audit && $request->user() !== null) {
            app(AuditLogger::class)->record('access_denied', null, null, [
                'route' => $request->route()?->getName(),
                'method' => $request->method(),
                'path' => $request->path(),
            ], label: (string) ($request->route()?->getName() ?? $request->path()));
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('dashboard')->with('toast', ['type' => 'error', 'message' => $message]);
    }
}
