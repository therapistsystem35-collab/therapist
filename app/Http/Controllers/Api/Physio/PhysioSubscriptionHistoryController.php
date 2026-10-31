<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Subscriptions\Services\TherapistSubscriptionHistoryService;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioSubscriptionHistoryController extends Controller
{
    public function __invoke(
        Request $request,
        TherapistSubscriptionHistoryService $history,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->therapistProfile;
        abort_if($profile === null, 404, 'Therapist profile not found.');
        Gate::authorize('view', $profile);

        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));

        $paginator = $history->paginateForTherapist(
            (int) $user->id,
            [
                'record_type' => (string) $request->query('record_type', TherapistSubscriptionHistoryService::RECORD_TYPE_ALL),
                'order' => (string) $request->query('order', 'newest'),
                'date' => (string) $request->query('date', 'all'),
                'search' => (string) $request->query('search', ''),
                'status' => (string) $request->query('status', 'all'),
            ],
            $perPage,
            $page,
        );

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
