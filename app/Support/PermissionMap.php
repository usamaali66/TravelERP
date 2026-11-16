<?php

namespace App\Support;

use App\Enums\PermissionSwitch;

/**
 * Resolves a route name to the feature switch(es) it needs, from config/permissions.php.
 *
 * Order: always-allowed list, explicit custom entries, then the standard suffix rules
 * (.index = View, .create/.store = Create ...) applied to the resource prefix.
 * A route that resolves to nothing is denied by EnsurePermission.
 */
final class PermissionMap
{
    public const ALWAYS = 'always';

    /**
     * @return list<array{0: string, 1: string}>|string|null list of [feature, switch] requirements,
     *                                                       self::ALWAYS, or null when the route is unmapped
     */
    public static function for(?string $routeName): array|string|null
    {
        if ($routeName === null || $routeName === '') {
            return null;
        }

        foreach (config('permissions.always', []) as $pattern) {
            if ($pattern === $routeName || (str_ends_with($pattern, '*') && str_starts_with($routeName, substr($pattern, 0, -1)))) {
                return self::ALWAYS;
            }
        }

        $custom = config('permissions.custom', []);
        if (array_key_exists($routeName, $custom)) {
            return self::normalize($custom[$routeName]);
        }

        $dot = strrpos($routeName, '.');
        if ($dot === false) {
            return null;
        }

        $prefix = substr($routeName, 0, $dot);
        $suffix = substr($routeName, $dot + 1);
        $feature = config('permissions.resources', [])[$prefix] ?? null;
        $switch = config('permissions.suffixes', [])[$suffix] ?? null;

        if ($feature === null || $switch === null) {
            return null;
        }

        return [[$feature, $switch]];
    }

    public static function isMapped(?string $routeName): bool
    {
        return self::for($routeName) !== null;
    }

    /**
     * @param  array<int, mixed>  $entry  ['feature', 'switch'] or [['f1', 's1'], ['f2', 's2']]
     * @return list<array{0: string, 1: string}>
     */
    private static function normalize(array $entry): array
    {
        $requirements = is_array($entry[0] ?? null) ? $entry : [$entry];

        return array_values(array_map(
            fn (array $pair): array => [(string) $pair[0], PermissionSwitch::from((string) $pair[1])->value],
            $requirements
        ));
    }
}
