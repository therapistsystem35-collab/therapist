<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patients;

use App\Domains\Patients\Actions\ListRecentPatientsAction;
use App\Domains\Patients\DTO\Patient\RecentPatientData;
use Illuminate\Http\JsonResponse;

/**
 * "Recent patients" for the Physio topbar search, fetched each time the
 * search opens with an empty query. Physio-only via the physio-api group.
 */
final class RecentPatientsJsonController
{
    public function __invoke(ListRecentPatientsAction $action): JsonResponse
    {
        $patients = $action->execute((int) auth()->id());

        return response()
            ->json([
                'data' => array_map(
                    static fn (RecentPatientData $patient): array => $patient->toArray(),
                    $patients,
                ),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
