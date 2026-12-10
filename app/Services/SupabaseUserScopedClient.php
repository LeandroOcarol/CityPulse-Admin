<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SupabaseUserScopedClient
{
    public function hasPublishableKey(): bool
    {
        $key = (string) config('services.supabase.key');
        if ($key === '' || str_contains(strtolower($key), 'service_role')) {
            return false;
        }

        if (str_starts_with($key, 'sb_publishable_')) {
            return true;
        }

        $parts = explode('.', $key);
        if (count($parts) !== 3) {
            return false;
        }
        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);
        return is_array($payload) && ($payload['role'] ?? null) === 'anon';
    }

    public function profile(string $token, string $userId): ?array
    {
        $rows = $this->request($token)->timeout(8)->connectTimeout(3)->get('/rest/v1/profiles', [
            'select' => 'id,role,is_active,first_name,last_name',
            'id' => 'eq.'.$userId,
            'limit' => 1,
        ])->throw()->json();

        $profile = is_array($rows) && isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
        return $profile !== null && (string) ($profile['id'] ?? '') === $userId ? $profile : null;
    }

    public function submissions(string $token, string $userId): array
    {
        $rows = $this->request($token)->timeout(8)->connectTimeout(3)->get('/rest/v1/ccpo_dataset_submissions', [
            'select' => '*',
            'submitted_by' => 'eq.'.$userId,
            'order' => 'created_at.desc',
        ])->throw()->json();

        return is_array($rows) ? $rows : [];
    }

    public function insertSubmission(string $token, array $values): array
    {
        $rows = $this->request($token)->timeout(12)->connectTimeout(3)->withHeaders(['Prefer' => 'return=representation'])
            ->post('/rest/v1/ccpo_dataset_submissions', $values)->throw()->json();

        if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0])) {
            throw new RuntimeException('Supabase did not return the staged submission.');
        }

        return $rows[0];
    }

    public function updateSubmission(string $token, string $id, array $values): array
    {
        $rows = $this->request($token)->timeout(8)->connectTimeout(3)->withHeaders(['Prefer' => 'return=representation'])
            ->patch('/rest/v1/ccpo_dataset_submissions?id=eq.'.rawurlencode($id), $values)
            ->throw()->json();

        if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0])) {
            throw new RuntimeException('Supabase did not update the staged submission.');
        }

        return $rows[0];
    }

    public function uploadObject(string $token, string $path, string $contents, string $contentType): void
    {
        $this->request($token)->timeout(30)->connectTimeout(3)->withHeaders([
            'Content-Type' => $contentType,
            'x-upsert' => 'false',
        ])->withBody($contents, $contentType)
            ->post('/storage/v1/object/ccpo-datasets/'.str_replace('%2F', '/', rawurlencode($path)))
            ->throw();
    }

    public function downloadObject(string $token, string $path): string
    {
        return $this->request($token)->timeout(30)->connectTimeout(3)
            ->get('/storage/v1/object/ccpo-datasets/'.str_replace('%2F', '/', rawurlencode($path)))
            ->throw()->body();
    }

    public function deleteObject(string $token, string $path): void
    {
        throw new RuntimeException('CCPO original deletion is disabled; use the trusted Admin orphan-cleanup procedure.');
    }

    private function request(string $token): PendingRequest
    {
        $url = rtrim((string) config('services.supabase.url'), '/');
        $key = (string) config('services.supabase.key');
        if ($url === '' || !$this->hasPublishableKey() || trim($token) === '') {
            throw new RuntimeException('Supabase user-scoped configuration is incomplete.');
        }

        return Http::acceptJson()->withHeaders([
            'apikey' => $key,
            'Authorization' => 'Bearer '.trim($token),
        ])->baseUrl($url);
    }
}
