<?php

namespace App\Http\Controllers;

use App\Http\Controllers\CrimeRecordController;
use App\Services\DatasetManagementService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DatasetManagementController extends Controller
{
    public function index(
        Request $request,
        DatasetManagementService $service
    )
    {
        $activeTab = $request->query('tab', 'historical') === 'crime' ? 'crime' : 'historical';
        if ($activeTab === 'crime') {
            return view('admin.datasets.index', array_merge(
                ['activeTab' => $activeTab],
                app(CrimeRecordController::class)->directoryData($request)
            ));
        }

        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', 'all'));
        $coverageFrom = trim((string) $request->query('coverage_from', ''));
        $coverageTo = trim((string) $request->query('coverage_to', ''));
        $dateRangeError = null;
        foreach (['coverageFrom' => &$coverageFrom, 'coverageTo' => &$coverageTo] as $label => &$value) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($value !== '' && ($date === false || $date->format('Y-m-d') !== $value)) {
                $dateRangeError = 'Coverage dates must use valid calendar dates in YYYY-MM-DD format.';
                $value = '';
            }
        }
        unset($value);
        if ($coverageFrom !== '' && $coverageTo !== '' && $coverageFrom > $coverageTo) {
            $dateRangeError = 'Coverage From must be on or before Coverage To.';
        }
        $inventoryError = null;
        try {
            $inventory = collect($service->inventory());
        } catch (\Throwable $exception) {
            report($exception);
            $inventory = collect($service->localInventory());
            $inventoryError = 'Institutional submission inventory is temporarily unavailable. Local staged datasets remain available.';
        }
        $hasStagedDatasets = $inventory->isNotEmpty();
        $summary = [
            'total' => $inventory->count(),
            'pending_review' => $inventory->where('review_status', 'pending_review')->count(),
            'imported' => $inventory->where('import_status', 'completed')->count(),
            'rejected' => $inventory->where('review_status', 'rejected')->count(),
        ];
        $items = $inventory->filter(function (array $item) use ($search, $status, $coverageFrom, $coverageTo) {
            $matchesSearch = $search === '' || str_contains(strtolower(json_encode($item)), strtolower($search));
            $matchesStatus = $status === '' || $status === 'all' || ($item['status'] ?? '') === $status;
            $start = $item['declared_coverage_start'] ?? null;
            $end = $item['declared_coverage_end'] ?? null;
            $matchesFrom = $coverageFrom === '' || ($end !== null && $end >= $coverageFrom);
            $matchesTo = $coverageTo === '' || ($start !== null && $start <= $coverageTo);
            return $matchesSearch && $matchesStatus && $matchesFrom && $matchesTo;
        })->sortByDesc('uploaded_at')->values();

        $perPage = 10;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $datasets = new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => $request->query()]
        );

        $coverageSummary = $service->coverageSummary();
        $coverageSummary['can_confirm_zero_reporting'] = strtolower((string) session('admin_user.role', '')) === 'admin'
            && session('admin_user.is_active', true) !== false
            && ($coverageSummary['available'] ?? false) === true
            && ($coverageSummary['retrieval_error'] ?? false) !== true;

        return view('admin.datasets.index', [
            'activeTab' => $activeTab,
            'datasets' => $datasets,
            'search' => $search,
            'status' => $status,
            'coverageFrom' => $coverageFrom,
            'coverageTo' => $coverageTo,
            'dateRangeError' => $dateRangeError,
            'hasStagedDatasets' => $hasStagedDatasets,
            'inventoryError' => $inventoryError,
            'summary' => $summary,
            'coverageSummary' => $coverageSummary,
        ]);
    }

    public function create(DatasetManagementService $service)
    {
        return view('admin.datasets.create', [
            'maxUploadKilobytes' => $service->maxUploadKilobytes(),
        ]);
    }

    public function store(Request $request, DatasetManagementService $service)
    {
        $validated = $request->validate([
            'source_organization' => ['required', 'string', 'max:120'],
            'dataset' => ['required', 'file', 'max:'.$service->maxUploadKilobytes()],
            'declared_coverage_start' => ['nullable', 'date'],
            'declared_coverage_end' => ['nullable', 'date', 'after_or_equal:declared_coverage_start'],
        ]);

        try {
            $record = $service->stage($validated['dataset'], $validated['source_organization'], [
                'declared_coverage_start' => $validated['declared_coverage_start'] ?? null,
                'declared_coverage_end' => $validated['declared_coverage_end'] ?? null,
            ]);
        } catch (\Throwable $exception) {
            return back()->withInput()->withErrors(['dataset' => $exception->getMessage()]);
        }

        return redirect()->route('admin.datasets.show', $record['id'])
            ->with('status', 'Dataset staged for local validation. No operational records were imported.');
    }

    public function show(string $id, DatasetManagementService $service)
    {
        $dataset = $service->find($id);
        abort_if($dataset === null, 404);
        return view('admin.datasets.show', compact('dataset'));
    }

    public function discard(string $id, DatasetManagementService $service)
    {
        abort_unless($service->discard($id), 404);
        return redirect()->route('admin.datasets.index')->with('status', 'Dataset staging record discarded.');
    }

    public function validateSubmission(string $id, DatasetManagementService $service)
    {
        try { $service->validateSubmission($id); }
        catch (\Throwable $exception) { return back()->withErrors(['dataset' => $exception->getMessage()]); }
        return back()->with('status', 'Dataset validation completed. Review the result before approval.');
    }

    public function approveSubmission(Request $request, string $id, DatasetManagementService $service)
    {
        $request->validate(['coverage_confirmed' => ['accepted']]);
        try { $service->approveSubmission($id, (string) session('admin_user.id'), true); }
        catch (\Throwable $exception) { return back()->withErrors(['dataset' => $exception->getMessage()]); }
        return back()->with('status', 'Dataset approved for controlled processing.');
    }

    public function rejectSubmission(Request $request, string $id, DatasetManagementService $service)
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        try { $service->rejectSubmission($id, (string) session('admin_user.id'), $validated['reason']); }
        catch (\Throwable $exception) { return back()->withErrors(['dataset' => $exception->getMessage()]); }
        return redirect()->route('admin.datasets.index')->with('status', 'Dataset rejected and retained for audit.');
    }

    public function processSubmission(string $id, DatasetManagementService $service)
    {
        try { $service->processSubmission($id); }
        catch (\Throwable $exception) { return back()->withErrors(['dataset' => $exception->getMessage()]); }
        return back()->with('status', 'Dataset processed into a reviewable private artifact.');
    }

    public function importSubmission(string $id, DatasetManagementService $service)
    {
        try { $service->importSubmission($id, (string) session('admin_user.id')); }
        catch (\Throwable $exception) { return back()->withErrors(['dataset' => $exception->getMessage()]); }
        return redirect()->route('admin.datasets.show', $id)->with('status', 'Historical records imported transactionally.');
    }

    public function confirmZeroReporting(Request $request, DatasetManagementService $service)
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m-d'],
            'source_organization' => ['required', 'string', 'max:120'],
            'evidence_reference' => ['required', 'string', 'max:500'],
            'geographic_coverage_confirmed' => ['accepted'],
            'submission_identifier' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        try {
            $service->confirmZeroReportingMonth(substr($validated['month'], 0, 7), $validated['source_organization'], $validated['evidence_reference'], (string) session('admin_user.id'), true, $validated['submission_identifier'] ?? null, $validated['notes'] ?? null);
        } catch (\Throwable $exception) {
            return back()->withInput()->withErrors(['zero_reporting' => $exception->getMessage()]);
        }
        return back()->with('status', 'Evidence-backed zero-reporting month confirmed.');
    }
}
