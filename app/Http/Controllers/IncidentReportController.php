<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
                'auth.users as au',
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
                'au.email'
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

        $statistics = DB::table('incidents')
            ->selectRaw('COUNT(*) AS total_incidents')
            ->selectRaw(
                "COUNT(*) FILTER (WHERE status = 'Pending') AS pending_incidents"
            )
            ->first();

        $incidentTypes = DB::table('incident_types')
            ->orderBy('incident_name')
            ->get(['type_id', 'incident_name']);

        return view('admin.incident-reports.index', [
            'incidents' => $incidents,
            'totalIncidents' => (int) ($statistics->total_incidents ?? 0),
            'pendingIncidents' => (int) ($statistics->pending_incidents ?? 0),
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

        $incident = $this->getIncident($id);

        abort_if(!$incident, 404);

        return view('admin.incident-reports.show', [
            'incident' => $incident,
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
        $this->requireAdmin();

        $incident = DB::table('incidents')
            ->where('incident_id', $id)
            ->first(['image_url']);

        abort_if(!$incident, 404);

        $objectKey = $incident->image_url ?? null;

        if (!is_string($objectKey) || $objectKey === '') {
            abort(404);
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
        return DB::table('incidents as i')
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
                'auth.users as au',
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
                'it.requires_photo',
                'p.first_name',
                'p.last_name',
                'p.phone_number',
                'p.profile_image_url',
                'au.email',
                'gz.zone_name',
                'gz.zone_type'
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
            )
            ->first();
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
