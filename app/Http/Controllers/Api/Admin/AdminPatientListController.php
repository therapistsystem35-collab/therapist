<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AdminPatientService;
use App\Http\Requests\Api\AdminPatientListRequest;
use App\Http\Resources\Api\Admin\AdminPatientListItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React list: authorize → AdminPatientFilterData → AdminPatientService.
 */
final class AdminPatientListController extends Controller
{
    public function __invoke(
        AdminPatientListRequest $request,
        AdminPatientService $patientService,
    ): JsonResponse {
        Gate::authorize('viewAny', Patient::class);

        $filters = $request->filters();
        $perPage = $request->perPage();
        $page = $request->page();

        $paginator = $patientService->list($filters, $perPage, $page);

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $page = 1;
            $paginator = $patientService->list($filters, $perPage, $page);
        }

        return response()->json([
            'data' => AdminPatientListItemResource::collection($paginator->items())->resolve(),
            'meta' => [
                'page' => $page,
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'filters' => [
                    'search' => $filters->search,
                    'therapist_search' => $filters->therapistSearch,
                    'case' => $filters->caseStatusFilter,
                    'account' => $filters->accountStatusFilter,
                ],
            ],
        ]);
    }
}
