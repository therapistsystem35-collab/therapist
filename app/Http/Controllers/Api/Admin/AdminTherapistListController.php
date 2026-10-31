<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistService;
use App\Http\Requests\Api\AdminTherapistListRequest;
use App\Http\Resources\Api\Admin\AdminTherapistListItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React list: authorize → FilterTherapistsDTO → TherapistService.
 */
final class AdminTherapistListController extends Controller
{
    public function __invoke(
        AdminTherapistListRequest $request,
        TherapistService $therapistService,
    ): JsonResponse {
        Gate::authorize('viewAny', TherapistProfile::class);

        $filters = $request->filters();
        $page = $request->page();
        $paginator = $therapistService->getFilteredTherapists($filters, $page);

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $paginator = $therapistService->getFilteredTherapists($filters, 1);
            $page = 1;
        }

        return response()->json([
            'data' => AdminTherapistListItemResource::collection($paginator->items())->resolve(),
            'meta' => [
                'page' => $page,
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'filters' => [
                    'search' => $filters->search,
                    'status' => $filters->status,
                    'plan_id' => $filters->planId,
                    'ending_within' => $filters->endingWithin,
                ],
            ],
        ]);
    }
}
