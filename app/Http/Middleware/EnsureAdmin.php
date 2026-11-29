<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->session()->get('admin_user');
        $role = strtolower(trim((string) data_get($admin, 'role', '')));

        if ($role !== 'admin') {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Administrator access required.',
                ], $admin === null ? 401 : 403);
            }

            if ($admin === null) {
                return redirect()->route('admin.login');
            }

            abort(403, 'Administrator access required.');
        }

        $expiresAt = $request->session()->get(
            'supabase_token_expires_at'
        );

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
