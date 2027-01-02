<?php

namespace App\Support\Backoffice;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Which admin shell the current request is in: the old /admin (admin.*) or the new /backoffice
 * (backoffice.*). Both serve the same controllers and page views (routes/web/admin/panel.php).
 * Inside the backoffice, route('admin.x') resolves to backoffice.x when that exists, so a page's
 * links, forms and redirects keep the user in the shell they opened it in.
 */
final class AdminShell
{
    public const BACKOFFICE = 'backoffice';

    public const ADMIN = 'admin';

    public static function isBackoffice(): bool
    {
        return request()->is(self::BACKOFFICE, self::BACKOFFICE.'/*');
    }

    /** Layout every admin page extends through admin.layouts.app. */
    public static function layout(): string
    {
        return self::isBackoffice() ? 'backoffice.layouts.app' : 'admin.layouts.legacy';
    }

    /** URL path of the current shell, for the few scripts that build admin URLs by hand. */
    public static function basePath(): string
    {
        return '/'.(self::isBackoffice() ? self::BACKOFFICE : self::ADMIN);
    }

    /** Maps an admin.* route name to the backoffice one while in the backoffice. */
    public static function routeName(string $name): string
    {
        if (! Str::startsWith($name, self::ADMIN.'.') || ! self::isBackoffice()) {
            return $name;
        }

        $mapped = self::BACKOFFICE.Str::after($name, self::ADMIN);

        return Route::has($mapped) ? $mapped : $name;
    }

    /** URL of an old-admin route, also from inside the backoffice (the "switch to old admin" link). */
    public static function legacyRoute(string $name, array $parameters = []): string
    {
        return app('url')->toRoute(Route::getRoutes()->getByName($name), $parameters, true);
    }

    /** Whether the current route is one of the given shell-relative names ("bookings.*"). */
    public static function routeIs(string ...$patterns): bool
    {
        $prefix = (self::isBackoffice() ? self::BACKOFFICE : self::ADMIN).'.';

        return request()->routeIs(...array_map(fn (string $pattern) => $prefix.$pattern, $patterns));
    }
}
