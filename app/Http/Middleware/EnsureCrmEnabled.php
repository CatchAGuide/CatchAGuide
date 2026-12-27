<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The CRM pages exist only while CRM_ENABLED is on; it goes live as a whole (D43).
 */
class EnsureCrmEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('crm.enabled'), 404);

        return $next($request);
    }
}
