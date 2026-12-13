<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Services\PersonalDataMasker;
use App\Services\SupabaseIncidentV2Client;
use App\Services\SupabaseIncidentV2Exception;

class IncidentReportController extends Controller
{
    private const INCIDENT_IMAGE_BUCKET = 'incident-images';
    private const INCIDENT_IMAGE_MAX_BYTES = 8388608;

    /*
    |--------------------------------------------------------------------------
    | ADMIN ACCESS
    |--------------------------------------------------------------------------
    */

    private function requireAdmin(): void
    {
        $admin = session('admin_user', []);

        if (
            !is_array($admin) ||
            strtolower((string) ($admin['role'] ?? '')) !== 'admin' ||
            !is_string($admin['id'] ?? null) ||
            !Str::isUuid($admin['id'])
        ) {
            abort(403, 'Administrator access required.');
        }

        if ($this->supabaseTokenExpired()) {
            session()->forget([
                'admin_user',
                'supabase_access_token',
                'supabase_token_expires_at',
            ]);
            abort(401, 'Administrator session expired.');
        }
    }

    private function v2Enabled(): bool
    {
        return (bool) config('services.incident_v2.enabled', false);
    }

    private function supabaseTokenExpired(): bool
    {
        $expiresAt = session('supabase_token_expires_at');

        return !is_numeric($expiresAt) || (int) $expiresAt <= now()->timestamp;
    }

    private function v2Token(): string
    {
        $this->requireAdmin();
        $token = session('supabase_access_token');

        if (!is_string($token) || trim($token) === '') {
            abort(401, 'Administrator session expired.');
        }

        return $token;
    }

    private function rpc(string $function, array $payload): mixed
    {
        if ((bool) config('services.incident_v2.maintenance', false)) {
            abort(503, 'Incident review is temporarily unavailable.');
        }

        try {
            return app(SupabaseIncidentV2Client::class)->call(
                $function,
                $payload,
                $this->v2Token()
            );
        } catch (SupabaseIncidentV2Exception $exception) {
            Log::warning('Incident V2 RPC failed', [
                'function' => $function,
                'sql_state' => $exception->sqlState,
                'http_status' => $exception->httpStatus,
            ]);

            abort($exception->httpStatus, match ($exception->sqlState) {
                '42501' => 'You are not authorized to review incidents.',
                '22023' => 'Please check the incident review details.',
                '23505', 'PT409' => 'This incident changed. Reload it and confirm the latest details.',
                'PT503' => 'Incident review is temporarily unavailable.',
                default => 'Incident review is temporarily unavailable.',
            });
        }
    }

    /*
    |--------------------------------------------------------------------------
    | INCIDENT REPORTS DIRECTORY
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $search = trim((string) $request->get('search', ''));
        $status = trim((string) $request->get('status', 'all'));
        $type = trim((string) $request->get('type', 'all'));

        $query = DB::table('incidents as i')
            ->leftJoin(
                'incident_types as it',
                'it.type_id',
                '=',
                'i.type_id'
            )
            ->leftJoin(
                'profiles as p',
                'p.id',
                '=',
                'i.user_id'
            )
            ->leftJoin(
                config('database.default') === 'pgsql_runtime'
                    ? 'incident_contract.laravel_tourist_directory as au'
                    : 'auth.users as au',
                'au.id',
                '=',
                'i.user_id'
            )
            ->select(
                'i.incident_id',
                'i.user_id',
                'i.type_id',
                'i.zone_id',
                'i.other_type',
                'i.title',
                'i.description',
                'i.image_url',
                'i.status',
                'i.reviewed_at',
                'i.reviewed_by',
                'i.created_at',
                'it.incident_name',
                'it.report_category',
                'p.first_name',
                'p.last_name',
            )
            ->selectRaw(
                'CASE
                    WHEN i.location IS NOT NULL
                    THEN extensions.ST_Y(i.location::extensions.geometry)
                    ELSE NULL
                END AS latitude'
            )
            ->selectRaw(
                'CASE
                    WHEN i.location IS NOT NULL
                    THEN extensions.ST_X(i.location::extensions.geometry)
                    ELSE NULL
                END AS longitude'
            );

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $term = '%' . $search . '%';

                $q->where('i.title', 'ilike', $term)
                    ->orWhere('i.description', 'ilike', $term)
                    ->orWhere('it.incident_name', 'ilike', $term)
                    ->orWhere('i.other_type', 'ilike', $term)
                    ->orWhere('p.first_name', 'ilike', $term)
                    ->orWhere('p.last_name', 'ilike', $term)
                    ->orWhere('au.email', 'ilike', $term);
            });
        }

        if ($status !== 'all') {
            $query->where('i.status', $status);
        }

        if ($type !== 'all') {
            $query->where('i.type_id', $type);
        }

        $incidents = $query
            ->orderByDesc('i.created_at')
            ->paginate(8)
            ->withQueryString();

        $statistics = null;
        $statisticsAvailable = true;

        try {
            $statistics = DB::table('incidents')
                ->selectRaw('COUNT(*) AS total_incidents')
                ->selectRaw(
                    "COUNT(*) FILTER (WHERE status = 'Pending') AS pending_incidents"
                )
                ->selectRaw(
                    "COUNT(*) FILTER (WHERE status = 'Approved') AS approved_incidents"
                )
                ->selectRaw(
                    "COUNT(*) FILTER (WHERE status = 'Rejected') AS rejected_incidents"
                )
                ->first();
        } catch (\Throwable $exception) {
            report($exception);
            $statisticsAvailable = false;
        }

        $incidentTypes = DB::table('incident_types')
            ->orderBy('incident_name')
            ->get(['type_id', 'incident_name']);

        return view('admin.incident-reports.index', [
            'incidents' => $incidents,
            'totalIncidents' => $statistics?->total_incidents,
            'pendingIncidents' => $statistics?->pending_incidents,
            'approvedIncidents' => $statistics?->approved_incidents,
            'rejectedIncidents' => $statistics?->rejected_incidents,
            'statisticsAvailable' => $statisticsAvailable,
            'incidentTypes' => $incidentTypes,
            'search' => $search,
            'status' => $status,
            'type' => $type,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | INCIDENT DETAILS
    |--------------------------------------------------------------------------
    */

    public function show($id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        if ($this->v2Enabled()) {
            $this->requireAdmin();
        }

        $incident = $this->getIncident($id);

        abort_if(!$incident, 404);

        // Only masked presentation values leave the controller for the view.
        // The original profile values remain unchanged in the database.
        $incident->email = PersonalDataMasker::email($incident->email ?? null);
        $incident->phone_number = PersonalDataMasker::phone($incident->phone_number ?? null);

        $revisions = collect();
        if ($this->v2Enabled()) {
            $this->requireAdmin();
            $revisions = DB::table('incident_location_revisions')
                ->where('incident_id', $id)
                ->orderByDesc('review_version')
                ->select([
                    'incident_location_revisions.revision_id',
                    'incident_location_revisions.action',
                    'incident_location_revisions.reviewed_by',
                    'incident_location_revisions.recorded_at',
                    'incident_location_revisions.reason',
                ])
                ->selectRaw('CASE WHEN old_location IS NOT NULL THEN extensions.ST_Y(old_location::extensions.geometry) END AS old_latitude')
                ->selectRaw('CASE WHEN old_location IS NOT NULL THEN extensions.ST_X(old_location::extensions.geometry) END AS old_longitude')
                ->selectRaw('extensions.ST_Y(new_location::extensions.geometry) AS new_latitude')
                ->selectRaw('extensions.ST_X(new_location::extensions.geometry) AS new_longitude')
                ->get();
        }

        return view('admin.incident-reports.show', [
            'incident' => $incident,
            'revisions' => $revisions,
            'incidentV2Enabled' => $this->v2Enabled(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | PRIVATE INCIDENT IMAGE PROXY
    |--------------------------------------------------------------------------
    |
    | The browser requests this Laravel endpoint.
    | Laravel verifies the administrator session.
    |
    | The Supabase service role key remains on the server.
    | It is never included in HTML or returned to the browser.
    |
    */

    public function image($id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }
        $this->requireAdmin();
        $admin = session('admin_user');
        if (Schema::hasColumn('profiles', 'is_active') && !DB::table('profiles')
            ->where('id', $admin['id'])
            ->where('role', 'admin')
            ->where('is_active', true)
            ->exists()) {
            abort(403, 'Administrator access required.');
        }

        $incident = DB::table('incidents')
            ->where('incident_id', $id)
            ->first(['image_url', 'user_id']);

        abort_if(!$incident, 404);

        $objectKey = $incident->image_url ?? null;

        if (!is_string($objectKey) || $objectKey === '') {
            abort(404);
        }

        $ownerKey = explode('/', $objectKey, 2)[0] ?? '';
        if (!is_string($incident->user_id ?? null) ||
            !hash_equals(strtolower($incident->user_id), strtolower($ownerKey))) {
            Log::warning('Incident image proxy: ownership mismatch', ['incident_id' => $id]);
            abort(403);
        }

        if (!$this->isValidIncidentImageKey($objectKey)) {
            Log::warning(
                'Incident image proxy: invalid storage key',
                ['incident_id' => $id]
            );

            abort(422);
        }

        /*
        |--------------------------------------------------------------------------
        | SERVER-ONLY SUPABASE CREDENTIALS
        |--------------------------------------------------------------------------
        */

        $supabaseUrl = rtrim(
            (string) config('services.supabase.url', ''),
            '/'
        );

        $serviceRoleKey = trim(
            (string) config(
                'services.supabase.service_role_key',
                ''
            )
        );

        if ($supabaseUrl === '' || $serviceRoleKey === '') {
            Log::error(
                'Incident image proxy: service role configuration missing',
                [
                    'incident_id' => $id,
                    'has_supabase_url' => $supabaseUrl !== '',
                    'has_service_role_key' => $serviceRoleKey !== '',
                ]
            );

            return $this->privateImageError(503);
        }

        /*
        |--------------------------------------------------------------------------
        | BUILD PRIVATE STORAGE OBJECT URL
        |--------------------------------------------------------------------------
        */

        $encodedObjectKey = collect(
            explode('/', $objectKey)
        )
            ->map(function ($segment) {
                return rawurlencode($segment);
            })
            ->implode('/');

        $objectUrl = $supabaseUrl .
            '/storage/v1/object/authenticated/' .
            rawurlencode(self::INCIDENT_IMAGE_BUCKET) .
            '/' .
            $encodedObjectKey;

        /*
        |--------------------------------------------------------------------------
        | DOWNLOAD IMAGE USING SERVER AUTHORIZATION
        |--------------------------------------------------------------------------
        */

        try {
            $storageResponse = Http::withHeaders([
                'apikey' => $serviceRoleKey,
                'Authorization' => 'Bearer ' . $serviceRoleKey,
                'Accept' => 'image/jpeg, image/png, image/webp',
            ])
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions([
                    'allow_redirects' => false,

                    'on_headers' => static function (
                        \Psr\Http\Message\ResponseInterface $response
                    ): void {
                        $length = trim(
                            $response->getHeaderLine('Content-Length')
                        );

                        if ($length !== '' && ctype_digit($length)) {
                            $parsed = filter_var(
                                $length,
                                FILTER_VALIDATE_INT,
                                [
                                    'options' => [
                                        'min_range' => 0,
                                    ],
                                ]
                            );

                            if (
                                $parsed === false ||
                                $parsed > self::INCIDENT_IMAGE_MAX_BYTES
                            ) {
                                throw new \RuntimeException(
                                    'Incident image exceeds size limit.'
                                );
                            }
                        }
                    },

                    'progress' => static function (
                        $downloadTotal,
                        $downloadedBytes,
                        $uploadTotal,
                        $uploadedBytes
                    ): void {
                        if (
                            $downloadedBytes >
                            self::INCIDENT_IMAGE_MAX_BYTES
                        ) {
                            throw new \RuntimeException(
                                'Incident image exceeds size limit.'
                            );
                        }
                    },
                ])
                ->get($objectUrl);

        } catch (\Throwable $exception) {
            Log::warning(
                'Incident image proxy: storage request failed',
                [
                    'incident_id' => $id,
                    'exception_type' => get_class($exception),
                ]
            );

            return $this->privateImageError(502);
        }

        /*
        |--------------------------------------------------------------------------
        | HANDLE STORAGE ERRORS
        |--------------------------------------------------------------------------
        */

        if ($storageResponse->status() === 404) {
            Log::warning(
                'Incident image proxy: object not found',
                ['incident_id' => $id]
            );

            abort(404);
        }

        if (!$storageResponse->successful()) {
            $payload = $storageResponse->json();

            $errorCode = is_array($payload)
                ? ($payload['code'] ?? $payload['error_code'] ?? null)
                : null;

            Log::warning(
                'Incident image proxy: upstream response failed',
                [
                    'incident_id' => $id,
                    'upstream_status' => $storageResponse->status(),
                    'supabase_error_code' =>
                        is_string($errorCode)
                            ? mb_substr($errorCode, 0, 80)
                            : null,
                ]
            );

            return $this->privateImageError(502);
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATE IMAGE TYPE
        |--------------------------------------------------------------------------
        */

        $declaredMime = strtolower(trim(
            explode(
                ';',
                (string) $storageResponse->header('Content-Type'),
                2
            )[0]
        ));

        if (
            !in_array(
                $declaredMime,
                $this->allowedIncidentImageMimes(),
                true
            )
        ) {
            Log::warning(
                'Incident image proxy: unsupported MIME',
                [
                    'incident_id' => $id,
                    'declared_mime' => $declaredMime,
                ]
            );

            return $this->privateImageError(415);
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATE BODY SIZE AND CONTENT
        |--------------------------------------------------------------------------
        */

        $imageContents = $storageResponse->body();
        $receivedBytes = strlen($imageContents);

        if (
            $receivedBytes === 0 ||
            $receivedBytes > self::INCIDENT_IMAGE_MAX_BYTES
        ) {
            Log::warning(
                'Incident image proxy: invalid image size',
                [
                    'incident_id' => $id,
                    'received_bytes' => $receivedBytes,
                ]
            );

            return $this->privateImageError(
                $receivedBytes > self::INCIDENT_IMAGE_MAX_BYTES
                    ? 413
                    : 502
            );
        }

        $contentLength = trim(
            (string) $storageResponse->header('Content-Length')
        );

        if ($contentLength !== '') {
            if (
                !ctype_digit($contentLength) ||
                (int) $contentLength !== $receivedBytes
            ) {
                Log::warning(
                    'Incident image proxy: incomplete image download',
                    [
                        'incident_id' => $id,
                        'declared_content_length' => $contentLength,
                        'received_bytes' => $receivedBytes,
                    ]
                );

                return $this->privateImageError(502);
            }
        }

        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))
            ->buffer($imageContents);

        if ($detectedMime !== $declaredMime) {
            Log::warning(
                'Incident image proxy: MIME mismatch',
                [
                    'incident_id' => $id,
                    'declared_mime' => $declaredMime,
                    'detected_mime' => $detectedMime,
                ]
            );

            return $this->privateImageError(415);
        }

        /*
        |--------------------------------------------------------------------------
        | RETURN PRIVATE IMAGE
        |--------------------------------------------------------------------------
        */

        return response($imageContents, 200, [
            'Content-Type' => $declaredMime,
            'Content-Length' => (string) $receivedBytes,
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE PRIVATE STORAGE KEY
    |--------------------------------------------------------------------------
    */

    private function isValidIncidentImageKey($objectKey): bool
    {
        return is_string($objectKey) &&
            strlen($objectKey) <= 256 &&
            preg_match(
                '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}\/[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}\.(?:jpg|png|webp)$/i',
                $objectKey
            ) === 1;
    }

    private function allowedIncidentImageMimes(): array
    {
        return [
            'image/jpeg',
            'image/png',
            'image/webp',
        ];
    }

    private function privateImageError(int $status)
    {
        return response(
            'Incident image unavailable.',
            $status,
            [
                'Cache-Control' =>
                    'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | APPROVE / REJECT INCIDENT REPORT
    |--------------------------------------------------------------------------
    */

    public function updateStatus(Request $request, $id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $incident = DB::table('incidents')
            ->where('incident_id', $id)
            ->first();

        abort_if(!$incident, 404);

        if ($this->v2Enabled()) {
            $validated = $request->validate([
                'status' => ['required', 'in:Approved,Rejected'],
                'expected_version' => ['required', 'integer', 'min:0'],
                'confirmed_location' => ['required', 'accepted'],
                'latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'longitude' => ['nullable', 'numeric', 'between:-180,180'],
                'reason' => ['nullable', 'string', 'max:1000'],
            ]);

            if ($validated['status'] === 'Approved' &&
                ($validated['latitude'] === null || $validated['longitude'] === null)) {
                return back()->withErrors(['latitude' => 'A confirmed location is required for approval.']);
            }

            $this->rpc('review_incident_v2', [
                'p_incident_id' => (int) $id,
                'p_expected_version' => (int) $validated['expected_version'],
                'p_status' => $validated['status'],
                'p_latitude' => $validated['status'] === 'Approved' ? (float) $validated['latitude'] : null,
                'p_longitude' => $validated['status'] === 'Approved' ? (float) $validated['longitude'] : null,
                'p_reason' => $validated['reason'] ?? null,
            ]);

            return redirect()->route('admin.incident-reports.show', $id)
                ->with('success', 'Incident review saved successfully.');
        }

        $validated = $request->validate([
            'status' => [
                'required',
                'in:Approved,Rejected',
            ],
        ]);

        if (($incident->status ?? null) !== 'Pending') {
            abort(
                409,
                'Only pending incident reports can be reviewed.'
            );
        }

        $admin = session('admin_user');
        $reviewedBy = null;

        if (
            is_array($admin) &&
            !empty($admin['id']) &&
            $this->isUuid($admin['id'])
        ) {
            $reviewedBy = $admin['id'];

        } elseif (
            is_object($admin) &&
            !empty($admin->id) &&
            $this->isUuid($admin->id)
        ) {
            $reviewedBy = $admin->id;
        }

        $updated = DB::table('incidents')
            ->where('incident_id', $id)
            ->where('status', 'Pending')
            ->update([
                'status' => $validated['status'],
                'reviewed_at' => now(),
                'reviewed_by' => $reviewedBy,
            ]);

        if ($updated !== 1) {
            abort(
                409,
                'The incident report is no longer pending.'
            );
        }

        return redirect()
            ->route('admin.incident-reports.show', $id)
            ->with(
                'success',
                'Incident report status updated successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | DELETE INCIDENT REPORT
    |--------------------------------------------------------------------------
    */

    public function destroy($id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        if ($this->v2Enabled()) {
            abort(410, 'Incident deletion is disabled during Incident V2.');
        }

        $incident = DB::table('incidents')
            ->where('incident_id', $id)
            ->first();

        abort_if(!$incident, 404);

        DB::table('incidents')
            ->where('incident_id', $id)
            ->delete();

        return redirect()
            ->route('admin.incident-reports.index')
            ->with(
                'success',
                'Incident report deleted successfully.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | SHARED INCIDENT QUERY
    |--------------------------------------------------------------------------
    */

    private function getIncident($id)
    {
        $columns = [
            'i.incident_id', 'i.user_id', 'i.type_id', 'i.zone_id', 'i.other_type',
            'i.title', 'i.description', 'i.image_url', 'i.status', 'i.reviewed_at',
            'i.reviewed_by', 'i.created_at', 'it.incident_name', 'it.report_category',
            'it.requires_photo', 'p.first_name', 'p.last_name', 'p.phone_number',
            'p.profile_image_url', 'au.email', 'gz.zone_name', 'gz.zone_type',
        ];
        if ($this->v2Enabled()) {
            $columns = array_merge($columns, [
                'i.occurred_at', 'i.review_version',
            ]);
        }

        $query = DB::table('incidents as i')
            ->leftJoin(
                'incident_types as it',
                'it.type_id',
                '=',
                'i.type_id'
            )
            ->leftJoin(
                'profiles as p',
                'p.id',
                '=',
                'i.user_id'
            )
            ->leftJoin(
                config('database.default') === 'pgsql_runtime'
                    ? 'incident_contract.laravel_tourist_directory as au'
                    : 'auth.users as au',
                'au.id',
                '=',
                'i.user_id'
            )
            ->leftJoin(
                'geofence_zones as gz',
                'gz.zone_id',
                '=',
                'i.zone_id'
            )
            ->where('i.incident_id', $id)
            ->select($columns);

        $query = $query
            ->selectRaw(
                'CASE
                    WHEN i.location IS NOT NULL
                    THEN extensions.ST_Y(i.location::extensions.geometry)
                    ELSE NULL
                END AS latitude'
            )
            ->selectRaw(
                'CASE
                    WHEN i.location IS NOT NULL
                    THEN extensions.ST_X(i.location::extensions.geometry)
                    ELSE NULL
                END AS longitude'
            );

        if ($this->v2Enabled()) {
            $query
                ->selectRaw('CASE WHEN i.proposed_location IS NOT NULL THEN extensions.ST_Y(i.proposed_location::extensions.geometry) END AS proposed_latitude')
                ->selectRaw('CASE WHEN i.proposed_location IS NOT NULL THEN extensions.ST_X(i.proposed_location::extensions.geometry) END AS proposed_longitude')
                ->selectRaw('CASE WHEN i.verified_location IS NOT NULL THEN extensions.ST_Y(i.verified_location::extensions.geometry) END AS verified_latitude')
                ->selectRaw('CASE WHEN i.verified_location IS NOT NULL THEN extensions.ST_X(i.verified_location::extensions.geometry) END AS verified_longitude');
        }

        return $query->first();
    }

    public function correctLocation(Request $request, $id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }
        if (!$this->v2Enabled()) {
            abort(404);
        }

        $validated = $request->validate([
            'expected_version' => ['required', 'integer', 'min:0'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'reason' => ['required', 'string', 'min:1', 'max:1000'],
            'confirmed_location' => ['required', 'accepted'],
        ]);

        $this->rpc('correct_incident_location_v2', [
            'p_incident_id' => (int) $id,
            'p_expected_version' => (int) $validated['expected_version'],
            'p_latitude' => (float) $validated['latitude'],
            'p_longitude' => (float) $validated['longitude'],
            'p_reason' => $validated['reason'],
        ]);

        return redirect()->route('admin.incident-reports.show', $id)
            ->with('success', 'Incident location correction saved successfully.');
    }

    /*
    |--------------------------------------------------------------------------
    | UUID CHECK
    |--------------------------------------------------------------------------
    */

    private function isUuid($value): bool
    {
        return is_string($value) &&
            preg_match(
                '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[1-5][0-9a-fA-F]{3}-[89abAB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}$/',
                $value
            ) === 1;
    }
}
