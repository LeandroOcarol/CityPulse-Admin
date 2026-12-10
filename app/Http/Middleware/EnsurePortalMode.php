<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePortalMode
{
    public function handle(Request $request, Closure $next, string $mode): Response
    {
        $configuredMode = config('citypulse.portal_mode');
        $validModes = config('citypulse.portal_modes', []);

        if (!in_array($configuredMode, $validModes, true)) {
            abort(503, 'CityPulse portal mode is invalid.');
        }

        if ($configuredMode !== $mode) {
            abort(404);
        }

        return $next($request);
    }
}
