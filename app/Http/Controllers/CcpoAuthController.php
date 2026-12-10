<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Services\SupabaseUserScopedClient;

class CcpoAuthController extends Controller
{
    public function showLogin()
    {
        $user = session('admin_user');
        if (strtolower(trim((string) data_get($user, 'role', ''))) === 'ccpo'
            && data_get($user, 'is_active', true) !== false
            && (int) session('supabase_token_expires_at', 0) > now()->timestamp) {
            return redirect()->route('ccpo.dashboard');
        }

        session()->forget(['admin_user', 'supabase_access_token', 'supabase_token_expires_at']);
        return view('ccpo.login');
    }

    public function login(Request $request, SupabaseUserScopedClient $supabase)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required']]);
        $url = rtrim((string) config('services.supabase.url'), '/');
        $key = config('services.supabase.key');

        if ($url === '' || !$key || !$supabase->hasPublishableKey()) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'Supabase configuration is missing.']);
        }

        try {
            $response = Http::timeout(10)->connectTimeout(3)->withHeaders(['apikey' => $key, 'Content-Type' => 'application/json'])
                ->post($url.'/auth/v1/token?grant_type=password', $credentials);
            $auth = $response->json();
            $userId = data_get($auth, 'user.id');
            if (!$response->successful() || !$userId) {
                return back()->withInput($request->only('email'))->withErrors(['email' => 'Invalid email or password.']);
            }

            $token = data_get($auth, 'access_token');
            if (!is_string($token) || trim($token) === '') {
                return back()->withInput($request->only('email'))->withErrors(['email' => 'Unable to establish a valid authentication session.']);
            }

            $profile = $supabase->profile($token, (string) $userId);
            $role = strtolower(trim((string) data_get($profile, 'role', '')));
            $isActive = (bool) data_get($profile, 'is_active', false);
            if (!$profile || $role !== 'ccpo' || !$isActive) {
                return back()->withInput($request->only('email'))->withErrors(['email' => 'Access denied. An active CCPO account is required.']);
            }

            $expiresAt = data_get($auth, 'expires_at');
            if (!is_numeric($expiresAt) && is_numeric(data_get($auth, 'expires_in'))) {
                $expiresAt = now()->timestamp + (int) $auth['expires_in'];
            }
            if (!is_numeric($expiresAt) || (int) $expiresAt <= now()->timestamp) {
                return back()->withInput($request->only('email'))->withErrors(['email' => 'Unable to establish a valid authentication session.']);
            }

            $request->session()->regenerate();
            session([
                'admin_user' => ['id' => $userId, 'email' => data_get($auth, 'user.email', $request->email), 'first_name' => data_get($profile, 'first_name', ''), 'last_name' => data_get($profile, 'last_name', ''), 'role' => 'ccpo', 'is_active' => true],
                'supabase_access_token' => $token,
                'supabase_token_expires_at' => (int) $expiresAt,
            ]);
            return redirect()->route('ccpo.dashboard');
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withInput($request->only('email'))->withErrors(['email' => 'Unable to connect to CityPulse. Please try again.']);
        }
    }

    public function logout(Request $request)
    {
        $request->session()->forget(['admin_user', 'supabase_access_token', 'supabase_token_expires_at']);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('ccpo.login');
    }
}
