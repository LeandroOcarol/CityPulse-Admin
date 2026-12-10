<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCcpo
{
    public function handle(Request $request, Closure $next): Response
    {
        $authorizer = app(\App\Services\PortalSessionAuthorizer::class);
        $user = $request->session()->get('admin_user');
        $role = strtolower(trim((string) data_get($user, 'role', '')));
        $expiresAt = $request->session()->get('supabase_token_expires_at');

        if (!$authorizer->isAuthorized($request, 'ccpo')) {
            $authorizer->invalidate($request);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'CCPO personnel access required.'], $user === null ? 401 : 403);
            }

            if ($user === null || !is_numeric($expiresAt) || (int) $expiresAt <= now()->timestamp) {
                return redirect()->route('ccpo.login');
            }

            abort(403, 'CCPO personnel access required.');
        }

        return $next($request);
    }
}
