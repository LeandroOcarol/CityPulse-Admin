<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class AdminAuthController extends Controller
{
    public function showLogin()
    {
        if ($this->hasValidAdminSession()) {
            return redirect()->route('admin.dashboard');
        }

        session()->forget([
            'admin_user',
            'supabase_access_token',
            'supabase_token_expires_at',
        ]);

        return view('admin.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $supabaseUrl = rtrim(config('services.supabase.url'), '/');
        $supabaseKey = config('services.supabase.key');

        if (!$supabaseUrl || !$supabaseKey) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Supabase configuration is missing.',
                ]);
        }

        try {
            $response = Http::withHeaders([
                'apikey' => $supabaseKey,
                'Content-Type' => 'application/json',
            ])->post(
                $supabaseUrl . '/auth/v1/token?grant_type=password',
                [
                    'email' => $request->email,
                    'password' => $request->password,
                ]
            );

            if (!$response->successful()) {
                return back()
                    ->withInput($request->only('email'))
                    ->withErrors([
                        'email' => 'Invalid email or password.',
                    ]);
            }

            $authData = $response->json();

            $userId = $authData['user']['id'] ?? null;

            if (!$userId) {
                return back()->withErrors([
                    'email' => 'Unable to identify this account.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Find the matching CityPulse profile
            |--------------------------------------------------------------------------
            |
            | This supports either:
            | profiles.id = auth.users.id
            | OR
            | profiles.user_id = auth.users.id
            |
            */

            $profile = null;

            if (Schema::hasColumn('profiles', 'id')) {
                $profile = DB::table('profiles')
                    ->where('id', $userId)
                    ->first();
            }

            if (!$profile && Schema::hasColumn('profiles', 'user_id')) {
                $profile = DB::table('profiles')
                    ->where('user_id', $userId)
                    ->first();
            }

            if (!$profile) {
                return back()
                    ->withInput($request->only('email'))
                    ->withErrors([
                        'email' => 'No CityPulse profile was found for this account.',
                    ]);
            }

            if (!isset($profile->role) || strtolower($profile->role) !== 'admin' ||
                (Schema::hasColumn('profiles', 'is_active') && !(bool) ($profile->is_active ?? false))) {
                return back()
                    ->withInput($request->only('email'))
                    ->withErrors([
                        'email' => 'Access denied. Administrator account required.',
                    ]);
            }

            $tokenExpiresAt = $authData['expires_at'] ?? null;

            if (!is_numeric($tokenExpiresAt)) {
                $expiresIn = $authData['expires_in'] ?? null;

                if (is_numeric($expiresIn) && (int) $expiresIn > 0) {
                    $tokenExpiresAt = now()->timestamp + (int) $expiresIn;
                }
            }

            if (!is_numeric($tokenExpiresAt) || (int) $tokenExpiresAt <= now()->timestamp) {
                return back()
                    ->withInput($request->only('email'))
                    ->withErrors([
                        'email' => 'Unable to establish a valid authentication session.',
                    ]);
            }

            $accessToken = $authData['access_token'] ?? null;

            if (!is_string($accessToken) || trim($accessToken) === '') {
                return back()
                    ->withInput($request->only('email'))
                    ->withErrors([
                        'email' => 'Unable to establish a valid authentication session.',
                    ]);
            }

            $request->session()->regenerate();

            session([
                'admin_user' => [
                    'id' => $userId,
                    'email' => $authData['user']['email'] ?? $request->email,
                    'first_name' => $profile->first_name ?? '',
                    'last_name' => $profile->last_name ?? '',
                    'role' => $profile->role,
                    'is_active' => true,
                ],
                'supabase_access_token' => $accessToken,
                'supabase_token_expires_at' => (int) $tokenExpiresAt,
            ]);

            return redirect()->route('admin.dashboard');

        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Unable to connect to CityPulse. Please try again.',
                ]);
        }
    }

    public function dashboard()
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        return view('admin.dashboard');
    }

    public function logout(Request $request)
    {
        $request->session()->forget([
            'admin_user',
            'supabase_access_token',
            'supabase_token_expires_at',
        ]);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function hasValidAdminSession(): bool
    {
        $admin = session('admin_user');
        $expiresAt = session('supabase_token_expires_at');

        return strtolower(trim((string) data_get($admin, 'role', ''))) === 'admin' &&
            data_get($admin, 'is_active', true) !== false &&
            is_numeric($expiresAt) &&
            (int) $expiresAt > now()->timestamp;
    }
}
