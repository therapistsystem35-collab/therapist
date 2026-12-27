<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use App\Http\Data\Patient\Portal\TherapistDetailData;
use Illuminate\Http\JsonResponse;

/**
 * Patient therapist detail. Read-only.
 */
final class PatientTherapistController
{
    public function show(string $patient, PatientRecords $records, PatientPortalService $portal, PhoneDisplayFormatter $phones): JsonResponse
    {
        $record = $records->relationship(PatientRecords::viewer(), $patient);

        return new JsonResponse(['data' => TherapistDetailData::forRelationship($portal->findPatientForTherapistDetail((int) $record->id), $phones)]);
    }
}
