<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Services\MedicationService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use App\Http\Resources\Api\Physio\PhysioMedicalHistoryBundleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class PhysioMedicalHistoryShowController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function __invoke(
        Request $request,
        string $patient,
        PatientService $patients,
        MedicalHistoryService $medicalHistory,
        SurgicalHistoryService $surgical,
        RehabilitationService $rehab,
        MedicationService $medications,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $patientUserId = (int) $owned->user_id;

        $bundle = new PhysioMedicalHistoryBundleResource(
            $owned,
            $medicalHistory->paginateChronicForPatient($patientUserId, 1, 50),
            $medicalHistory->paginateAllergiesForPatient($patientUserId, 1, 50),
            $surgical->paginateForPatient($patientUserId, 1, 50),
            $rehab->paginateForPatient($patientUserId, 1, 50),
            $medications->paginateForPatient($patientUserId, 1, 50),
            $medicalHistory->countChronicForPatient($patientUserId),
            $medicalHistory->countAllergiesForPatient($patientUserId),
            $surgical->countForPatient($patientUserId),
            $rehab->countForPatient($patientUserId),
            $medications->countForPatient($patientUserId),
        );

        return response()->json([
            'data' => $bundle->resolve(),
        ]);
    }
}
