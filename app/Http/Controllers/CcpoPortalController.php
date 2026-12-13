<?php

namespace App\Http\Controllers;

use App\Services\DatasetManagementService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class CcpoPortalController extends Controller
{
    public function dashboard(DatasetManagementService $service)
    {
        [$datasets, $available, $error] = $this->accountSubmissions($service);
        $recent = $datasets->take(5)->values();

        return view('ccpo.dashboard', [
            'datasets' => $recent,
            'submissionStats' => [
                'total' => $datasets->count(),
                'pending_review' => $datasets->where('review_status', 'pending_review')->count(),
                'approved' => $datasets->where('review_status', 'approved')->count(),
                'rejected' => $datasets->where('review_status', 'rejected')->count(),
            ],
            'submissionsAvailable' => $available,
            'submissionError' => $error,
        ]);
    }

    public function submissions(Request $request, DatasetManagementService $service)
    {
        [$datasets, $available, $error] = $this->accountSubmissions($service);

        $search = trim((string) $request->query('search', ''));
        $validationStatus = (string) $request->query('validation_status', 'all');
        $reviewStatus = (string) $request->query('review_status', 'all');
        $hasFilters = $search !== '' || $validationStatus !== 'all' || $reviewStatus !== 'all';

        if ($available) {
            $datasets = $datasets->filter(function (array $dataset) use ($search, $validationStatus, $reviewStatus): bool {
                $filename = strtolower((string) ($dataset['original_filename'] ?? ''));
                $matchesSearch = $search === '' || str_contains($filename, strtolower($search));
                $matchesValidation = $validationStatus === 'all' || ($dataset['validation_status'] ?? null) === $validationStatus;
                $matchesReview = $reviewStatus === 'all' || ($dataset['review_status'] ?? null) === $reviewStatus;

                return $matchesSearch && $matchesValidation && $matchesReview;
            })->values();
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 10;
        $total = $datasets->count();
        $paginated = new LengthAwarePaginator(
            $datasets->forPage($page, $perPage)->values(),
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        );

        return view('ccpo.submissions.index', [
            'datasets' => $paginated,
            'submissionsAvailable' => $available,
            'submissionError' => $error,
            'search' => $search,
            'validationStatus' => $validationStatus,
            'reviewStatus' => $reviewStatus,
            'validationStatuses' => ['pending', 'validating', 'validation_failed', 'ready_for_import'],
            'reviewStatuses' => ['pending_review', 'approved', 'rejected'],
            'hasFilters' => $hasFilters,
        ]);
    }

    public function create(DatasetManagementService $service)
    {
        return view('ccpo.submissions.create', [
            'maxUploadKilobytes' => $service->maxUploadKilobytes(),
            'sourceOrganization' => (string) config('citypulse.ccpo_source_organization'),
        ]);
    }

    public function store(Request $request, DatasetManagementService $service)
    {
        $validated = $request->validate([
            'coverage_start' => ['nullable', 'date'],
            'coverage_end' => ['nullable', 'date', 'after_or_equal:coverage_start'],
            'dataset' => ['required', 'file', 'max:'.$service->maxUploadKilobytes(), 'mimes:csv,xlsx'],
        ]);

        $sourceOrganization = trim((string) config('citypulse.ccpo_source_organization'));
        if ($sourceOrganization === '') {
            return back()->withInput()->withErrors(['dataset' => 'The authorized CCPO source organization is not configured.']);
        }

        try {
            $record = $service->stage($validated['dataset'], $sourceOrganization, [
                'submitted_by' => (string) session('admin_user.id'),
                'declared_coverage_start' => $validated['coverage_start'] ?? null,
                'declared_coverage_end' => $validated['coverage_end'] ?? null,
                'source_type' => 'ccpo_institutional_submission',
            ]);
        } catch (\Throwable $exception) {
            return back()->withInput()->withErrors(['dataset' => $exception->getMessage()]);
        }

        return redirect()->route('ccpo.submissions.index')->with('status', 'Submission received for validation. It did not modify official crime records.');
    }

    private function accountSubmissions(DatasetManagementService $service): array
    {
        try {
            $userId = (string) session('admin_user.id');
            $datasets = collect($service->inventory())
                ->filter(fn (array $item) => ($item['submitted_by'] ?? null) === $userId)
                ->sortByDesc(fn (array $item): string => (string) ($item['uploaded_at'] ?? '').'|'.(string) ($item['id'] ?? ''))
                ->values();

            return [$datasets, true, null];
        } catch (\Throwable $exception) {
            report($exception);

            return [collect(), false, 'Submission history is temporarily unavailable. Please try again later.'];
        }
    }
}
