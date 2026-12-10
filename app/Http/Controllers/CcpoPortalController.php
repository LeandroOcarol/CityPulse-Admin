<?php

namespace App\Http\Controllers;

use App\Services\DatasetManagementService;
use Illuminate\Http\Request;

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

    public function submissions(DatasetManagementService $service)
    {
        [$datasets, $available, $error] = $this->accountSubmissions($service);

        return view('ccpo.submissions.index', [
            'datasets' => $datasets,
            'submissionsAvailable' => $available,
            'submissionError' => $error,
        ]);
    }

    public function create(DatasetManagementService $service)
    {
        return view('ccpo.submissions.create', ['maxUploadKilobytes' => $service->maxUploadKilobytes()]);
    }

    public function store(Request $request, DatasetManagementService $service)
    {
        $validated = $request->validate([
            'source_organization' => ['required', 'string', 'max:120'],
            'coverage_start' => ['nullable', 'date'],
            'coverage_end' => ['nullable', 'date', 'after_or_equal:coverage_start'],
            'dataset' => ['required', 'file', 'max:'.$service->maxUploadKilobytes(), 'mimes:csv,xlsx'],
        ]);

        try {
            $record = $service->stage($validated['dataset'], $validated['source_organization'], [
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
                ->sortByDesc('uploaded_at')
                ->values();

            return [$datasets, true, null];
        } catch (\Throwable $exception) {
            report($exception);

            return [collect(), false, 'Submission history is temporarily unavailable. Please try again later.'];
        }
    }
}
