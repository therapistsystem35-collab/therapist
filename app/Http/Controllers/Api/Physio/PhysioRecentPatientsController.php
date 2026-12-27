<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\RecentPatientsService;
use App\Http\Data\Physio\Patients\RecentPatientRowData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The therapist's recently opened patients (session only, newest first), for the Patients search.
 *
 * GET /api/physio/recent-patients
 *
 * The profile endpoint records each visit after its access check, so only the therapist's own,
 * live patients ever appear; the service drops any that were removed since.
 */
final class PhysioRecentPatientsController
{
    public function index(Request $request, RecentPatientsService $recent): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        return (new JsonResponse([
            'data' => array_map(RecentPatientRowData::forPatient(...), $recent->list((int) $request->user()?->id)),
        ]))->header('Cache-Control', 'no-store, private');
    }
}
