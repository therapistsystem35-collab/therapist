<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PhysioPatientListService;
use App\Http\Requests\Api\PhysioPatientListRequest;
use App\Http\Resources\Api\Physio\PhysioPatientListItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\Cursor;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React list: authorize → filter DTO → PhysioPatientListService.
 */
final class PhysioPatientListController extends Controller
{
    public function __invoke(
        PhysioPatientListRequest $request,
        PhysioPatientListService $listService,
    ): JsonResponse {
        Gate::authorize('viewAny', Patient::class);

        $therapistUserId = (int) $request->user()?->getAuthIdentifier();
        $filters = $request->filters();
        $perPage = $request->perPage();
        $cursorParam = $request->cursor();
        $cursor = $cursorParam !== null ? Cursor::fromEncoded($cursorParam) : null;

        $paginator = $listService->listForTherapist(
            therapistUserId: $therapistUserId,
            filters: $filters,
            perPage: $perPage,
            cursor: $cursor,
        );

        $total = $request->wantsTotal()
            ? $listService->countForTherapist($therapistUserId, $filters)
            : null;

        return response()->json([
            'data' => PhysioPatientListItemResource::collection($paginator->items())->resolve(),
            'meta' => [
                'per_page' => $perPage,
                'total' => $total,
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
                'filters' => [
                    'search' => $filters->search,
                    'case' => $filters->caseStatusFilter,
                    'account' => $filters->accountStatusFilter,
                    'practice' => $filters->practiceTypeFilter,
                    'is_default' => $filters->isDefault(),
                ],
            ],
        ]);
    }
}
