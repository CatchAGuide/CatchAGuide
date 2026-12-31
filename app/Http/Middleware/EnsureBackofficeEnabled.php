<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The new admin at /backoffice exists only while BACKOFFICE_ENABLED is on.
 */
class EnsureBackofficeEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('backoffice.enabled'), 404);

        return $next($request);
    }
}
