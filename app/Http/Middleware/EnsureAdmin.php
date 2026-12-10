<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $authorizer = app(\App\Services\PortalSessionAuthorizer::class);
        if (config('citypulse.portal_mode') !== 'admin') {
            abort(404);
        }

        $admin = $request->session()->get('admin_user');
        $role = strtolower(trim((string) data_get($admin, 'role', '')));
        $expiresAt = $request->session()->get('supabase_token_expires_at');

        if (!$authorizer->isAuthorized($request, 'admin')) {
            $authorizer->invalidate($request);
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Administrator access required.',
                ], $admin === null ? 401 : 403);
            }

            if ($admin === null) {
                return redirect()->route('admin.login');
            }

            if ($role !== 'admin' || data_get($admin, 'is_active', true) === false) {
                abort(403, 'Administrator access required.');
            }

            return redirect()->route('admin.login');
        }

        if (!is_numeric($expiresAt) || (int) $expiresAt <= now()->timestamp) {
            $request->session()->forget([
                'admin_user',
                'supabase_access_token',
                'supabase_token_expires_at',
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Administrator authentication has expired.',
                ], 401);
            }

            return redirect()->route('admin.login');
        }

        return $next($request);
    }
}
