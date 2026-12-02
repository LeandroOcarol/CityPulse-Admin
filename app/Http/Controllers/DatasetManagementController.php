<?php

namespace App\Http\Controllers;

use App\Services\DatasetManagementService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DatasetManagementController extends Controller
{
    public function index(Request $request, DatasetManagementService $service)
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', 'all'));
        $items = collect($service->inventory())->filter(function (array $item) use ($search, $status) {
            $matchesSearch = $search === '' || str_contains(strtolower(json_encode($item)), strtolower($search));
            $matchesStatus = $status === '' || $status === 'all' || ($item['status'] ?? '') === $status;
            return $matchesSearch && $matchesStatus;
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

        return view('admin.datasets.index', compact('datasets', 'search', 'status'));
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
        ]);

        try {
            $record = $service->stage($validated['dataset'], $validated['source_organization']);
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
}
