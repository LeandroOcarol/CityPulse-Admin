<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SupabaseIncidentV2Exception extends \RuntimeException
{
    public function __construct(
        public readonly ?string $sqlState,
        public readonly int $httpStatus,
        string $message = 'Incident operation failed.'
    ) {
        parent::__construct($message);
    }
}

class SupabaseIncidentV2Client
{
    public function call(string $function, array $payload, string $accessToken): mixed
    {
        $url = rtrim((string) config('services.supabase.url'), '/');
        $key = trim((string) config('services.supabase.key'));

        if ($url === '' || $key === '') {
            throw new SupabaseIncidentV2Exception('PT503', 503);
        }

        try {
            $response = Http::withHeaders([
                'apikey' => $key,
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->connectTimeout(5)->timeout(15)->post(
                $url . '/rest/v1/rpc/' . rawurlencode($function),
                $payload
            );
        } catch (\Throwable $exception) {
            report($exception);
            throw new SupabaseIncidentV2Exception('PT503', 503);
        }

        if (!$response->successful()) {
            throw $this->exceptionFor($response);
        }

        return $response->json();
    }

    private function exceptionFor(Response $response): SupabaseIncidentV2Exception
    {
        $body = $response->json();
        $state = is_array($body) ? ($body['code'] ?? null) : null;
        $state = is_string($state) ? $state : null;

        $status = match ($state) {
            '42501' => 403,
            '22023' => 422,
            '23505', 'PT409' => 409,
            'PT503' => 503,
            default => $response->status() === 401 ? 401 : 502,
        };

        return new SupabaseIncidentV2Exception($state, $status);
    }
}
