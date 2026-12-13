<?php
namespace App\Http\Controllers;

use App\Services\PersonalDataMasker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TouristAccountController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | TOURIST ACCOUNTS DIRECTORY
    |--------------------------------------------------------------------------
    |
    | Optimizations:
    | - One aggregate query for all three account statistics.
    | - Preserve existing filters and pagination.
    | - Retrieve only the columns required by the directory.
    |
    */

    public function index(Request $request)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $searchInput = $request->input('search', '');
        $periodInput = $request->input('period', 'all');
        $statusInput = $request->input('status', 'all');

        $search = is_string($searchInput)
            ? trim(mb_substr($searchInput, 0, 100))
            : '';

        $period = in_array(
            $periodInput,
            ['all', '7', '30', '90'],
            true
        ) ? $periodInput : 'all';

        $status = in_array(
            $statusInput,
            ['all', 'active', 'inactive'],
            true
        ) ? $statusInput : 'all';

        /*
        |--------------------------------------------------------------------------
        | ONE QUERY FOR TOTAL, ACTIVE AND INACTIVE COUNTS
        |--------------------------------------------------------------------------
        */

        $statistics = DB::table('profiles')
            ->where('role', 'tourist')
            ->selectRaw(
                'COUNT(*) AS total_tourists'
            )
            ->selectRaw(
                'COUNT(*) FILTER (WHERE is_active IS TRUE) AS active_tourists'
            )
            ->selectRaw(
                'COUNT(*) FILTER (WHERE is_active IS FALSE) AS inactive_tourists'
            )
            ->first();

        $totalTourists = (int) (
            $statistics->total_tourists ?? 0
        );

        $activeTourists = (int) (
            $statistics->active_tourists ?? 0
        );

        $inactiveTourists = (int) (
            $statistics->inactive_tourists ?? 0
        );

        /*
        |--------------------------------------------------------------------------
        | TOURIST DIRECTORY QUERY
        |--------------------------------------------------------------------------
        */

        $query = DB::table('profiles as p')
            ->leftJoin(
                config('database.default') === 'pgsql_runtime'
                    ? 'incident_contract.laravel_tourist_directory as u'
                    : 'auth.users as u',
                'u.id',
                '=',
                'p.id'
            )
            ->where('p.role', 'tourist')
            ->select(
                'p.id',
                'p.first_name',
                'p.last_name',
                'p.phone_number',
                'p.role',
                'p.profile_image_url',
                'p.is_active',
                'p.created_at',
                'u.email'
            );

        /*
        |--------------------------------------------------------------------------
        | SEARCH FILTER
        |--------------------------------------------------------------------------
        */

        if ($search !== '') {
            $searchTerm = '%' . $search . '%';

            $query->where(
                function ($q) use ($searchTerm) {
                    $q
                        ->where(
                            'p.first_name',
                            'ilike',
                            $searchTerm
                        )
                        ->orWhere(
                            'p.last_name',
                            'ilike',
                            $searchTerm
                        )
                        ->orWhereRaw(
                            "CONCAT(p.first_name, ' ', p.last_name) ILIKE ?",
                            [$searchTerm]
                        )
                        ->orWhere(
                            'p.phone_number',
                            'ilike',
                            $searchTerm
                        )
                        ->orWhere(
                            'u.email',
                            'ilike',
                            $searchTerm
                        );
                }
            );
        }

        /*
        |--------------------------------------------------------------------------
        | DATE FILTER
        |--------------------------------------------------------------------------
        */

        if ($period !== 'all') {
            $query->where(
                'p.created_at',
                '>=',
                now()->subDays((int) $period)
            );
        }

        /*
        |--------------------------------------------------------------------------
        | STATUS FILTER
        |--------------------------------------------------------------------------
        */

        if ($status === 'active') {
            $query->where('p.is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('p.is_active', false);
        }

        /*
        |--------------------------------------------------------------------------
        | PAGINATION
        |--------------------------------------------------------------------------
        |
        | Retain the original page size and ordering.
        |
        */

        $tourists = $query
            ->orderByDesc('p.is_active')
            ->orderByDesc('p.created_at')
            ->paginate(8)
            ->withQueryString();

        return view(
            'admin.tourist-accounts.index',
            [
                'tourists' => $tourists,
                'totalTourists' => $totalTourists,
                'activeTourists' => $activeTourists,
                'inactiveTourists' => $inactiveTourists,
                'search' => $search,
                'period' => $period,
                'status' => $status,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | TOURIST ACCOUNT DETAILS
    |--------------------------------------------------------------------------
    |
    | Previously:
    | - One tourist profile query.
    | - Two trip history queries.
    | - One reviews query.
    | - One incidents query.
    |
    | Now:
    | - One tourist profile query.
    | - One combined statistics query.
    |
    */

    public function show($id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $tourist = $this->getTourist($id);

        abort_if(!$tourist, 404);

        $maskedPhoneNumber = PersonalDataMasker::phone(
            $tourist->phone_number ?? null
        );
        $maskedEmail = PersonalDataMasker::email($tourist->email ?? null);

        unset($tourist->phone_number, $tourist->email);

        /*
        |--------------------------------------------------------------------------
        | COMBINED TOURIST ACTIVITY STATISTICS
        |--------------------------------------------------------------------------
        |
        | PostgreSQL executes these scalar subqueries
        | within one database request.
        |
        */

        $statistics = DB::selectOne(
            "
            SELECT
                (
                    SELECT COUNT(*)
                    FROM public.trip_history
                    WHERE user_id = ?
                ) AS trip_count,

                (
                    SELECT COUNT(*)
                    FROM public.trip_history
                    WHERE user_id = ?
                      AND status = 'Completed'
                ) AS completed_trips,

                (
                    SELECT COUNT(*)
                    FROM public.reviews
                    WHERE user_id = ?
                ) AS review_count,

                (
                    SELECT COUNT(*)
                    FROM public.incidents
                    WHERE user_id = ?
                ) AS incident_count
            ",
            [
                $id,
                $id,
                $id,
                $id,
            ]
        );

        $tripCount = (int) (
            $statistics->trip_count ?? 0
        );

        $completedTrips = (int) (
            $statistics->completed_trips ?? 0
        );

        $reviewCount = (int) (
            $statistics->review_count ?? 0
        );

        $incidentCount = (int) (
            $statistics->incident_count ?? 0
        );

        return view(
            'admin.tourist-accounts.show',
            [
                'tourist' => $tourist,
                'tripCount' => $tripCount,
                'completedTrips' => $completedTrips,
                'reviewCount' => $reviewCount,
                'incidentCount' => $incidentCount,
                'maskedPhoneNumber' => $maskedPhoneNumber,
                'maskedEmail' => $maskedEmail,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVATE / DEACTIVATE TOURIST ACCOUNT
    |--------------------------------------------------------------------------
    |
    | The update includes the role check and directly
    | identifies whether the tourist account exists.
    |
    | This removes the preliminary SELECT query.
    |
    */

    public function updateStatus(Request $request, $id)
    {
        if (!session()->has('admin_user')) {
            return redirect()->route('admin.login');
        }

        $validated = $request->validate([
            'is_active' => [
                'required',
                'boolean',
            ],
        ]);

        $isActive = (bool) $validated['is_active'];

        $affected = DB::table('profiles')
            ->where('id', $id)
            ->where('role', 'tourist')
            ->update([
                'is_active' => $isActive,
            ]);

        abort_if(
            $affected === 0,
            404,
            'Tourist account not found.'
        );

        $message = $isActive
            ? 'Tourist account reactivated successfully.'
            : 'Tourist account deactivated successfully.';

        return back()->with(
            'success',
            $message
        );
    }

    /*
    |--------------------------------------------------------------------------
    | SHARED TOURIST PROFILE QUERY
    |--------------------------------------------------------------------------
    */

    private function getTourist($id)
    {
        return DB::table('profiles as p')
            ->leftJoin(
                config('database.default') === 'pgsql_runtime'
                    ? 'incident_contract.laravel_tourist_directory as u'
                    : 'auth.users as u',
                'u.id',
                '=',
                'p.id'
            )
            ->where('p.id', $id)
            ->where('p.role', 'tourist')
            ->select(
                'p.id',
                'p.first_name',
                'p.last_name',
                'p.phone_number',
                'p.role',
                'p.profile_image_url',
                'p.is_active',
                'p.created_at',
                'u.email',
                'u.last_sign_in_at'
            )
            ->first();
    }
}
