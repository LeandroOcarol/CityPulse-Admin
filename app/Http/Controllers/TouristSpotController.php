<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\TouristSpotOperatingSchedule;
use RuntimeException;

class TouristSpotController extends Controller
{
    public function index(Request $request)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $search = trim(
            (string) $request->input('search', '')
        );

        $category = $request->input(
            'category',
            'all'
        );

        $status = $request->input(
            'status',
            'all'
        );

        $query = DB::table('tourist_spots')
            ->select(
                'tourist_id',
                'name',
                'description',
                'history',
                'image_url',
                'category',
                'address',
                'opening_hours',
                'created_at',
                'is_active'
            )
            ->selectRaw(
                'extensions.ST_Y(
                    location::extensions.geometry
                ) AS latitude'
            )
            ->selectRaw(
                'extensions.ST_X(
                    location::extensions.geometry
                ) AS longitude'
            );

        if ($search !== '') {

            $query->where(function ($subQuery) use ($search) {

                $subQuery
                    ->where(
                        'name',
                        'ilike',
                        '%' . $search . '%'
                    )
                    ->orWhere(
                        'category',
                        'ilike',
                        '%' . $search . '%'
                    )
                    ->orWhere(
                        'address',
                        'ilike',
                        '%' . $search . '%'
                    );

            });

        }

        if ($category !== 'all') {

            $query->where(
                'category',
                $category
            );

        }

        if ($status === 'active') {

            $query->where(
                'is_active',
                true
            );

        } elseif ($status === 'inactive') {

            $query->where(
                'is_active',
                false
            );

        }

        $touristSpots = $query
            ->orderByDesc('is_active')
            ->orderByDesc('created_at')
            ->paginate(8)
            ->withQueryString();

        $scheduleService = app(TouristSpotOperatingSchedule::class);
        $scheduleRows = $scheduleService->load($touristSpots->getCollection()->pluck('tourist_id')->all());
        $touristSpots->getCollection()->transform(function ($spot) use ($scheduleService, $scheduleRows) {
            $rows = $scheduleRows[$spot->tourist_id] ?? [];
            $spot->schedule_enabled = count($rows) === 7;
            $spot->schedule_rows = $rows;
            $spot->schedule_summary = $rows ? $scheduleService->summary($rows) : ($spot->opening_hours ?? null);
            $spot->schedule_status = $rows ? $scheduleService->currentStatus($rows) : null;
            return $spot;
        });

        $totalSpots = DB::table('tourist_spots')
            ->count();

        $activeSpots = DB::table('tourist_spots')
            ->where(
                'is_active',
                true
            )
            ->count();

        $inactiveSpots = DB::table('tourist_spots')
            ->where(
                'is_active',
                false
            )
            ->count();

        $totalCategories = DB::table('tourist_spots')
            ->whereNotNull('category')
            ->where(
                'category',
                '!=',
                ''
            )
            ->distinct()
            ->count('category');

        $categories = DB::table('tourist_spots')
            ->whereNotNull('category')
            ->where(
                'category',
                '!=',
                ''
            )
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view(
            'admin.tourist-spots.index',
            [
                'touristSpots' => $touristSpots,

                // Kept for compatibility with any older references.
                'spots' => $touristSpots,

                'search' => $search,
                'category' => $category,
                'status' => $status,
                'categories' => $categories,
                'scheduleAvailable' => app(TouristSpotOperatingSchedule::class)->available(),

                'totalSpots' => $totalSpots,
                'activeSpots' => $activeSpots,
                'inactiveSpots' => $inactiveSpots,

                'totalCategories' => $totalCategories,

                // Kept for compatibility with older references.
                'categoryCount' => $totalCategories,
            ]
        );
    }


    public function create()
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $categories = DB::table('tourist_spots')
            ->whereNotNull('category')
            ->where(
                'category',
                '!=',
                ''
            )
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view(
            'admin.tourist-spots.create',
            [
                'categories' => $categories,
                'scheduleAvailable' => app(TouristSpotOperatingSchedule::class)->available(),
            ]
        );
    }


    public function store(Request $request)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'required',
                'string',
            ],

            'history' => [
                'nullable',
                'string',
            ],

            'spot_photo' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],

            'category' => [
                'required',
                'string',
                'max:255',
            ],

            'address' => [
                'nullable',
                'string',
                'max:500',
            ],

            'opening_hours' => [
                'nullable',
                'string',
                'max:255',
            ],

            'schedule_enabled' => ['nullable', 'boolean'],
            'schedule_mode' => ['nullable', 'in:weekly,always,unavailable'],

            'latitude' => [
                'required',
                'numeric',
                'between:-90,90',
            ],

            'longitude' => [
                'required',
                'numeric',
                'between:-180,180',
            ],
        ]);

        $validated['name'] = trim($validated['name']);
        $validated['category'] = $this->canonicalCategory($validated['category']);
        $validated['description'] = trim($validated['description']);

        $schedule = $this->scheduleRows($request);
        if ($schedule) {
            $validated['opening_hours'] = app(TouristSpotOperatingSchedule::class)->summary($schedule);
        }

        try {

            $imageUrl = $this->resolveImageUrl(
                $request,
                null,
                $validated['name']
            );

        } catch (RuntimeException $exception) {

            return back()
                ->withInput()
                ->withErrors([
                    'spot_photo' =>
                        $exception->getMessage(),
                ]);

        }

        DB::transaction(function () use ($validated, $schedule, &$imageUrl) {
            $spotId = DB::table('tourist_spots')->insertGetId([
                'name' =>
                    $validated['name'],

                'description' =>
                    $validated['description'],

                'history' =>
                    $validated['history'] ?? null,

                'image_url' =>
                    $imageUrl,

                'category' =>
                    $validated['category'],

                'address' =>
                    $validated['address'] ?? null,

                'opening_hours' =>
                    $validated['opening_hours'] ?? null,

                'location' => DB::raw(
                    "extensions.ST_SetSRID(
                        extensions.ST_MakePoint(
                            {$validated['longitude']},
                            {$validated['latitude']}
                        ),
                        4326
                    )::extensions.geography"
                ),

                'is_active' =>
                    true,

                'created_at' =>
                    now(),
            ], 'tourist_id');

            $this->upsertSchedule($spotId, $schedule);
        });

        return redirect()
            ->route(
                'admin.tourist-spots.index'
            )
            ->with(
                'success',
                'Tourist spot added successfully.'
            );
    }


    public function show($id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $spot = $this->getSpot(
            $id
        );

        abort_if(
            !$spot,
            404
        );

        return view(
            'admin.tourist-spots.show',
            [
                'spot' => $spot,
                'scheduleAvailable' => app(TouristSpotOperatingSchedule::class)->available(),
            ]
        );
    }


    public function edit($id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $spot = $this->getSpot(
            $id
        );

        abort_if(
            !$spot,
            404
        );

        $categories = DB::table('tourist_spots')
            ->whereNotNull('category')
            ->where(
                'category',
                '!=',
                ''
            )
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view(
            'admin.tourist-spots.edit',
            [
                'spot' => $spot,
                'categories' => $categories,
                'scheduleAvailable' => app(TouristSpotOperatingSchedule::class)->available(),
            ]
        );
    }


    public function update(
        Request $request,
        $id
    ) {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $spot = $this->getSpot(
            $id
        );

        abort_if(
            !$spot,
            404
        );

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'required',
                'string',
            ],

            'history' => [
                'nullable',
                'string',
            ],

            'spot_photo' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],

            'category' => [
                'required',
                'string',
                'max:255',
            ],

            'address' => [
                'nullable',
                'string',
                'max:500',
            ],

            'opening_hours' => [
                'nullable',
                'string',
                'max:255',
            ],

            'schedule_enabled' => ['nullable', 'boolean'],
            'schedule_mode' => ['nullable', 'in:weekly,always,unavailable'],

            'latitude' => [
                'required',
                'numeric',
                'between:-90,90',
            ],

            'longitude' => [
                'required',
                'numeric',
                'between:-180,180',
            ],
        ]);

        $validated['name'] = trim($validated['name']);
        $validated['category'] = $this->canonicalCategory($validated['category']);
        $validated['description'] = trim($validated['description']);

        $schedule = $this->scheduleRows($request);
        if ($schedule) {
            $validated['opening_hours'] = app(TouristSpotOperatingSchedule::class)->summary($schedule);
        } elseif (!array_key_exists('opening_hours', $validated)) {
            // The refined editor omits the legacy input; preserve its value on
            // unrelated edits until a structured schedule is explicitly saved.
            $validated['opening_hours'] = $spot->opening_hours;
        }

        try {

            $imageUrl = $this->resolveImageUrl(
                $request,
                $spot->image_url,
                $validated['name']
            );

        } catch (RuntimeException $exception) {

            return back()
                ->withInput()
                ->withErrors([
                    'spot_photo' =>
                        $exception->getMessage(),
                ]);

        }

        DB::transaction(function () use ($validated, $schedule, $id, $imageUrl) {
            DB::table('tourist_spots')->where(
                'tourist_id',
                $id
            )
            ->update([
                'name' =>
                    $validated['name'],

                'description' =>
                    $validated['description'],

                'history' =>
                    $validated['history'] ?? null,

                'image_url' =>
                    $imageUrl,

                'category' =>
                    $validated['category'],

                'address' =>
                    $validated['address'] ?? null,

                'opening_hours' =>
                    $validated['opening_hours'] ?? null,

                'location' => DB::raw(
                    "extensions.ST_SetSRID(
                        extensions.ST_MakePoint(
                            {$validated['longitude']},
                            {$validated['latitude']}
                        ),
                        4326
                    )::extensions.geography"
                ),
            ]);

            $this->upsertSchedule($id, $schedule);
        });

        return redirect()
            ->route(
                'admin.tourist-spots.show',
                $id
            )
            ->with(
                'success',
                'Tourist spot updated successfully.'
            );
    }


    public function updateStatus(
        Request $request,
        $id
    ) {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $validated = $request->validate([
            'is_active' => [
                'required',
                'boolean',
            ],
        ]);

        $spotExists = DB::table('tourist_spots')
            ->where(
                'tourist_id',
                $id
            )
            ->exists();

        abort_if(
            !$spotExists,
            404
        );

        DB::table('tourist_spots')
            ->where(
                'tourist_id',
                $id
            )
            ->update([
                'is_active' =>
                    (bool) $validated['is_active'],
            ]);

        $message =
            (bool) $validated['is_active']
                ? 'Tourist spot reactivated successfully.'
                : 'Tourist spot deactivated successfully.';

        return back()
            ->with(
                'success',
                $message
            );
    }


    private function resolveImageUrl(
        Request $request,
        ?string $existingUrl,
        string $spotName
    ): ?string {
        if ($request->hasFile('spot_photo')) {
            return $this->uploadSpotPhoto(
                $request->file('spot_photo'),
                $spotName
            );
        }

        return $existingUrl;
    }

    private function scheduleRows(Request $request): ?array
    {
        $mode = $request->input('schedule_mode');
        if (!$mode && $request->boolean('schedule_enabled')) {
            $mode = 'weekly';
        }
        if (!$mode) {
            return null;
        }

        $service = app(TouristSpotOperatingSchedule::class);
        if (!$service->available()) {
            throw ValidationException::withMessages([
                'schedule' => 'Structured schedules are unavailable until the schedule table is deployed.',
            ]);
        }

        if ($mode === 'always') {
            return $service->normalize(collect(range(1, 7))->map(fn ($day) => [
                'day_of_week' => $day,
                'status' => 'open',
                'opens_at' => null,
                'closes_at' => null,
                'is_24_hours' => true,
            ])->all());
        }

        if ($mode === 'unavailable') {
            return $service->normalize(collect(range(1, 7))->map(fn ($day) => [
                'day_of_week' => $day,
                'status' => 'unknown',
                'opens_at' => null,
                'closes_at' => null,
                'is_24_hours' => false,
            ])->all());
        }

        $validator = Validator::make($request->all(), [
            'schedule' => ['required', 'array', 'size:7'],
            'schedule.*.day_of_week' => ['required', 'integer', 'between:1,7', 'distinct'],
            'schedule.*.status' => ['required', 'in:open,closed,24_hours,unknown'],
            'schedule.*.opens_at' => ['nullable', 'date_format:H:i'],
            'schedule.*.closes_at' => ['nullable', 'date_format:H:i'],
            'same_hours' => ['nullable', 'boolean'],
            'shared_opens_at' => ['nullable', 'date_format:H:i'],
            'shared_closes_at' => ['nullable', 'date_format:H:i'],
        ]);
        $validated = $validator->validate();

        $sameHours = filter_var($validated['same_hours'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($sameHours) {
            $hasOpenDay = collect($validated['schedule'])->contains(fn ($row) => ($row['status'] ?? null) === 'open');
            if ($hasOpenDay && (empty($validated['shared_opens_at']) || empty($validated['shared_closes_at']))) {
                throw ValidationException::withMessages([
                    'shared_opens_at' => 'Shared opening and closing times are required when open days use the same hours.',
                ]);
            }
        }

        $rows = collect($validated['schedule'])->map(function (array $row) use ($sameHours, $validated): array {
            $status = $row['status'];
            $is24 = $status === '24_hours';
            if ($status === '24_hours') {
                $status = 'open';
            }
            if ($sameHours && $status === 'open' && !$is24) {
                $row['opens_at'] = $validated['shared_opens_at'];
                $row['closes_at'] = $validated['shared_closes_at'];
            }
            return [
                'day_of_week' => $row['day_of_week'],
                'status' => $status,
                'opens_at' => $row['opens_at'] ?? null,
                'closes_at' => $row['closes_at'] ?? null,
                'is_24_hours' => $is24,
            ];
        })->all();

        try {
            return $service->normalize($rows);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'schedule' => $exception->getMessage(),
            ]);
        }
    }

    private function upsertSchedule($touristId, ?array $rows): void
    {
        if (!$rows || !app(TouristSpotOperatingSchedule::class)->available()) {
            return;
        }

        foreach ($rows as $row) {
            DB::table('tourist_spot_operating_hours')->updateOrInsert(
                [
                    'tourist_id' => $touristId,
                    'day_of_week' => $row['day_of_week'],
                ],
                [
                    'schedule_status' => $row['status'],
                    'opens_at' => $row['opens_at'],
                    'closes_at' => $row['closes_at'],
                    'is_24_hours' => $row['is_24_hours'],
                ]
            );
        }
    }

    private function decorateSpot(object $spot): object
    {
        $service = app(TouristSpotOperatingSchedule::class);
        // `load` returns a map keyed by tourist_id; keep legacy records untouched.
        $rows = $service->load([(int) $spot->tourist_id])[$spot->tourist_id] ?? [];
        $spot->schedule_enabled = count($rows) === 7;
        $spot->schedule_rows = $rows;
        $spot->schedule_summary = $rows ? $service->summary($rows) : ($spot->opening_hours ?? null);
        $spot->schedule_status = $rows ? $service->currentStatus($rows) : null;
        return $spot;
    }


    private function uploadSpotPhoto(
        UploadedFile $photo,
        string $spotName
    ): string {
        $supabaseUrl = rtrim(
            (string) env(
                'SUPABASE_URL'
            ),
            '/'
        );

        $secretKey = trim(
            (string) env(
                'SUPABASE_SECRET_KEY'
            )
        );

        $bucket = trim(
            (string) env(
                'SUPABASE_TOURIST_SPOT_BUCKET',
                'tourist-spots'
            )
        );

        if ($supabaseUrl === '') {

            throw new RuntimeException(
                'SUPABASE_URL is not configured.'
            );

        }

        if ($secretKey === '') {

            throw new RuntimeException(
                'SUPABASE_SECRET_KEY is not configured.'
            );

        }

        if ($bucket === '') {

            throw new RuntimeException(
                'The tourist spot Storage bucket is not configured.'
            );

        }

        $extension = strtolower(
            $photo->getClientOriginalExtension()
        );

        if ($extension === '') {

            $extension = match (
                $photo->getMimeType()
            ) {
                'image/png' =>
                    'png',

                'image/webp' =>
                    'webp',

                default =>
                    'jpg',
            };

        }

        $safeSpotName = Str::slug(
            $spotName
        );

        if ($safeSpotName === '') {

            $safeSpotName =
                'tourist-spot';

        }

        $fileName =
            $safeSpotName
            . '-'
            . Str::uuid()
            . '.'
            . $extension;

        $storagePath =
            'main-images/'
            . $fileName;

        $uploadUrl =
            $supabaseUrl
            . '/storage/v1/object/'
            . rawurlencode($bucket)
            . '/'
            . $this->encodeStoragePath(
                $storagePath
            );

        $fileContents = file_get_contents(
            $photo->getRealPath()
        );

        if ($fileContents === false) {

            throw new RuntimeException(
                'The selected photo could not be read.'
            );

        }

        $mimeType =
            $photo->getMimeType()
            ?: 'application/octet-stream';

        $response = Http::withHeaders([
            'apikey' =>
                $secretKey,

            'Authorization' =>
                'Bearer ' . $secretKey,

            'Content-Type' =>
                $mimeType,

            'x-upsert' =>
                'false',
        ])
            ->withBody(
                $fileContents,
                $mimeType
            )
            ->post(
                $uploadUrl
            );

        if (!$response->successful()) {

            throw new RuntimeException(
                'The photo could not be uploaded to Supabase Storage.'
            );

        }

        return
            $supabaseUrl
            . '/storage/v1/object/public/'
            . rawurlencode($bucket)
            . '/'
            . $this->encodeStoragePath(
                $storagePath
            );
    }


    private function encodeStoragePath(
        string $path
    ): string {
        return collect(
            explode(
                '/',
                $path
            )
        )
            ->map(
                fn ($segment) =>
                    rawurlencode($segment)
            )
            ->implode('/');
    }


    private function getSpot($id)
    {
        $spot = DB::table('tourist_spots')
            ->select(
                'tourist_id',
                'name',
                'description',
                'history',
                'image_url',
                'category',
                'address',
                'opening_hours',
                'created_at',
                'is_active'
            )
            ->selectRaw(
                'extensions.ST_Y(
                    location::extensions.geometry
                ) AS latitude'
            )
            ->selectRaw(
                'extensions.ST_X(
                    location::extensions.geometry
                ) AS longitude'
            )
            ->where(
                'tourist_id',
                $id
            )
            ->first();

        return $spot ? $this->decorateSpot($spot) : null;
    }

    private function canonicalCategory(string $category): string
    {
        $trimmed = trim($category);
        if ($trimmed === '') {
            return $trimmed;
        }

        $existing = DB::table('tourist_spots')
            ->whereRaw('LOWER(TRIM(category)) = LOWER(?)', [$trimmed])
            ->value('category');

        return $existing !== null && trim((string) $existing) !== ''
            ? (string) $existing
            : $trimmed;
    }
}
