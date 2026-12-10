<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPortal
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('citypulse.portal_mode') !== 'admin') {
            abort(404);
        }

        return $next($request);
    }
}
