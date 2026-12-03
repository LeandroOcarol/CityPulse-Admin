<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SafetyAlertController extends Controller
{
    private const EFFECTIVE_STATUSES = [
        'scheduled',
        'active',
        'inactive',
        'expired',
    ];

    /*
    |--------------------------------------------------------------------------
    | Safety Alerts Directory
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $this->requireAdmin();

        $search = trim($request->get('search', ''));
        $level = trim($request->get('level', 'all'));
        $status = trim($request->get('status', 'all'));
        $zone = trim($request->get('zone', 'all'));
        $now = now()->utc();

        if ($status !== 'all' && !in_array($status, self::EFFECTIVE_STATUSES, true)) {
            $status = 'all';
        }

        $query = DB::table('safety_alerts as sa')
            ->leftJoin(
                'geofence_zones as gz',
                'gz.zone_id',
                '=',
                'sa.zone_id'
            )
            ->leftJoin(
                'profiles as p',
                'p.id',
                '=',
                'sa.created_by'
            )
            ->select(
                'sa.alert_id',
                'sa.zone_id',
                'sa.title',
                'sa.message',
                'sa.alert_level',
                'sa.starts_at',
                'sa.ends_at',
                'sa.is_active',
                'sa.created_by',
                'sa.created_at',
                'gz.zone_name',
                'gz.zone_type',
                'p.first_name as creator_first_name',
                'p.last_name as creator_last_name'
            );

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where(
                    'sa.title',
                    'ilike',
                    '%' . $search . '%'
                )
                ->orWhere(
                    'sa.message',
                    'ilike',
                    '%' . $search . '%'
                )
                ->orWhere(
                    'gz.zone_name',
                    'ilike',
                    '%' . $search . '%'
                );
            });
        }

        if ($level !== 'all') {
            $query->where(
                'sa.alert_level',
                $level
            );
        }

        if ($status === 'active') {
            $this->applyEffectiveStatusFilter($query, 'active', $now);
        } elseif ($status === 'scheduled') {
            $this->applyEffectiveStatusFilter($query, 'scheduled', $now);
        } elseif ($status === 'inactive') {
            $this->applyEffectiveStatusFilter($query, 'inactive', $now);
        } elseif ($status === 'expired') {
            $this->applyEffectiveStatusFilter($query, 'expired', $now);
        }

        if ($zone !== 'all') {
            $query->where(
                'sa.zone_id',
                $zone
            );
        }

        $alerts = $query
            ->orderByDesc('sa.is_active')
            ->orderByDesc('sa.created_at')
            ->paginate(8)
            ->withQueryString();

        $alerts->getCollection()->transform(function ($alert) use ($now) {
            $alert->effective_status = $this->effectiveStatus($alert, $now);

            return $alert;
        });

        $stateRows = DB::table('safety_alerts')
            ->select('is_active', 'starts_at', 'ends_at', 'alert_level')
            ->get();

        $effectiveStatuses = $stateRows->map(function ($alert) use ($now) {
            return [
                'status' => $this->effectiveStatus($alert, $now),
                'alert_level' => $alert->alert_level,
            ];
        });

        $totalAlerts = $effectiveStatuses->count();
        $activeAlerts = $effectiveStatuses->where('status', 'active')->count();
        $inactiveAlerts = $effectiveStatuses->where('status', 'inactive')->count();
        $scheduledAlerts = $effectiveStatuses->where('status', 'scheduled')->count();
        $expiredAlerts = $effectiveStatuses->where('status', 'expired')->count();

        $emergencyAlerts = $effectiveStatuses
            ->where('alert_level', 'Emergency')
            ->count();

        $zones = $this->getZones();

        return view(
            'admin.safety-alerts.index',
            [
                'alerts' => $alerts,
                'totalAlerts' => $totalAlerts,
                'activeAlerts' => $activeAlerts,
                'inactiveAlerts' => $inactiveAlerts,
                'scheduledAlerts' => $scheduledAlerts,
                'expiredAlerts' => $expiredAlerts,
                'emergencyAlerts' => $emergencyAlerts,
                'zones' => $zones,
                'search' => $search,
                'level' => $level,
                'status' => $status,
                'zone' => $zone,
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Add Safety Alert
    |--------------------------------------------------------------------------
    */

    public function create()
    {
        $this->requireAdmin();

        return view(
            'admin.safety-alerts.create',
            [
                'zones' => $this->getZones(),
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Store Safety Alert
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $createdBy = $this->requireAdmin();

        $validated = $this->validateAlert($request);

        DB::table('safety_alerts')
            ->insert([
                'zone_id' => $validated['zone_id'],
                'title' => $validated['title'],
                'message' => $validated['message'],
                'alert_level' => $validated['alert_level'],
                'starts_at' => $this->toUtc(
                    $validated['starts_at']
                ),
                'ends_at' => !empty($validated['ends_at'])
                    ? $this->toUtc($validated['ends_at'])
                    : null,
                'is_active' => true,
                'created_by' => $createdBy,
                'created_at' => now(),
            ]);

        return redirect()
            ->route('admin.safety-alerts.index')
            ->with(
                'success',
                'Safety alert added successfully.'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Safety Alert Details
    |--------------------------------------------------------------------------
    */

    public function show($id)
    {
        $this->requireAdmin();

        $alert = $this->getAlert($id);

        abort_if(!$alert, 404);

        $alert->effective_status = $this->effectiveStatus($alert, now()->utc());

        return view(
            'admin.safety-alerts.show',
            [
                'alert' => $alert,
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Edit Safety Alert
    |--------------------------------------------------------------------------
    */

    public function edit($id)
    {
        $this->requireAdmin();

        $alert = $this->getAlert($id);

        abort_if(!$alert, 404);

        return view(
            'admin.safety-alerts.edit',
            [
                'alert' => $alert,
                'zones' => $this->getZones(),
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Update Safety Alert
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, $id)
    {
        $this->requireAdmin();

        $exists = DB::table('safety_alerts')
            ->where('alert_id', $id)
            ->exists();

        abort_if(!$exists, 404);

        $validated = $this->validateAlert($request);

        DB::table('safety_alerts')
            ->where('alert_id', $id)
            ->update([
                'zone_id' => $validated['zone_id'],
                'title' => $validated['title'],
                'message' => $validated['message'],
                'alert_level' => $validated['alert_level'],
                'starts_at' => $this->toUtc(
                    $validated['starts_at']
                ),
                'ends_at' => !empty($validated['ends_at'])
                    ? $this->toUtc($validated['ends_at'])
                    : null,
            ]);

        return redirect()
            ->route(
                'admin.safety-alerts.show',
                $id
            )
            ->with(
                'success',
                'Safety alert updated successfully.'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Activate / Deactivate
    |--------------------------------------------------------------------------
    */

    public function updateStatus(Request $request, $id)
    {
        $this->requireAdmin();

        $alert = DB::table('safety_alerts')
            ->where('alert_id', $id)
            ->first();

        abort_if(!$alert, 404);

        $validated = $request->validate([
            'is_active' => [
                'required',
                'boolean',
            ],
        ]);

        DB::table('safety_alerts')
            ->where('alert_id', $id)
            ->update([
                'is_active' => (bool) $validated['is_active'],
            ]);

        $message = $validated['is_active']
            ? 'Safety alert reactivated successfully.'
            : 'Safety alert deactivated successfully.';

        return back()->with(
            'success',
            $message
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Delete Safety Alert
    |--------------------------------------------------------------------------
    */

    public function destroy($id)
    {
        $this->requireAdmin();

        $alert = DB::table('safety_alerts')
            ->where('alert_id', $id)
            ->first();

        abort_if(!$alert, 404);

        DB::table('safety_alerts')
            ->where('alert_id', $id)
            ->delete();

        return redirect()
            ->route('admin.safety-alerts.index')
            ->with(
                'success',
                'Safety alert deleted successfully.'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Shared Alert Query
    |--------------------------------------------------------------------------
    */

    private function getAlert($id)
    {
        return DB::table('safety_alerts as sa')
            ->leftJoin(
                'geofence_zones as gz',
                'gz.zone_id',
                '=',
                'sa.zone_id'
            )
            ->leftJoin(
                'profiles as p',
                'p.id',
                '=',
                'sa.created_by'
            )
            ->where('sa.alert_id', $id)
            ->select(
                'sa.alert_id',
                'sa.zone_id',
                'sa.title',
                'sa.message',
                'sa.alert_level',
                'sa.starts_at',
                'sa.ends_at',
                'sa.is_active',
                'sa.created_by',
                'sa.created_at',
                'gz.zone_name',
                'gz.zone_type',
                'gz.radius_meters',
                'gz.alert_message',
                'p.first_name as creator_first_name',
                'p.last_name as creator_last_name'
            )
            ->first();
    }

    private function requireAdmin(): string
    {
        $admin = session('admin_user');
        $adminId = data_get($admin, 'id');
        $role = strtolower(trim((string) data_get($admin, 'role', '')));
        $expiresAt = session('supabase_token_expires_at');

        if (
            $role !== 'admin' ||
            !is_string($adminId) ||
            !Str::isUuid($adminId)
        ) {
            abort(403, 'Administrator access required.');
        }

        if (
            !is_numeric($expiresAt) ||
            (int) $expiresAt <= now()->timestamp
        ) {
            session()->forget([
                'admin_user',
                'supabase_access_token',
                'supabase_token_expires_at',
            ]);

            abort(401, 'Administrator session expired.');
        }

        return $adminId;
    }

    private function applyEffectiveStatusFilter($query, string $status, Carbon $now): void
    {
        $timestamp = $now->toDateTimeString();

        if ($status === 'inactive') {
            $query->where('sa.is_active', false);

            return;
        }

        $query->where('sa.is_active', true);

        if ($status === 'scheduled') {
            $query->where('sa.starts_at', '>', $timestamp);

            return;
        }

        if ($status === 'expired') {
            $query
                ->whereNotNull('sa.ends_at')
                ->where('sa.ends_at', '<=', $timestamp);

            return;
        }

        $query
            ->where('sa.starts_at', '<=', $timestamp)
            ->where(function ($subQuery) use ($timestamp) {
                $subQuery
                    ->whereNull('sa.ends_at')
                    ->orWhere('sa.ends_at', '>', $timestamp);
            });
    }

    private function effectiveStatus(object $alert, Carbon $now): string
    {
        if (!(bool) $alert->is_active) {
            return 'inactive';
        }

        $startsAt = Carbon::parse($alert->starts_at)->utc();

        if ($now->lt($startsAt)) {
            return 'scheduled';
        }

        if ($alert->ends_at !== null && $now->gte(Carbon::parse($alert->ends_at)->utc())) {
            return 'expired';
        }

        return 'active';
    }


    /*
    |--------------------------------------------------------------------------
    | Geofence Zones
    |--------------------------------------------------------------------------
    */

    private function getZones()
    {
        return DB::table('geofence_zones')
            ->orderBy('zone_name')
            ->get([
                'zone_id',
                'zone_name',
                'zone_type',
            ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */

    private function validateAlert(Request $request): array
    {
        return $request->validate([
            'zone_id' => [
                'required',
                'integer',
                'exists:geofence_zones,zone_id',
            ],
            'title' => [
                'required',
                'string',
                'max:255',
            ],
            'message' => [
                'required',
                'string',
            ],
            'alert_level' => [
                'required',
                'in:Low,Medium,High,Emergency',
            ],
            'starts_at' => [
                'required',
                'date',
            ],
            'ends_at' => [
                'nullable',
                'date',
                'after:starts_at',
            ],
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Date Conversion
    |--------------------------------------------------------------------------
    */

    private function toUtc($value)
    {
        return Carbon::parse(
            $value,
            'Asia/Manila'
        )->utc();
    }


}
