<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Requests\PatientSleepPatternRules;
use App\Domains\Patients\Services\PatientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The patient's sleep pattern on the medical history page. Also read by the case brief context.
 */
final class PhysioSleepPatternController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PhysioCaseSessionGuard $guard,
    ) {}

    public function update(Request $request, string $patient): JsonResponse
    {
        $id = EncryptedId::decode($patient);
        $therapistId = (int) auth()->id();
        $this->guard->authorizePatientOwnership($id, $therapistId);
        $record = $this->patients->findForTherapist($id, $therapistId);
        abort_if($record === null, 404);
        Gate::authorize('update', $record);

        $validated = $request->validate(PatientSleepPatternRules::rules(), PatientSleepPatternRules::messages());
        $updated = $this->patients->updateSleepPattern($record, $validated['sleepPatternForm'] ?? null);

        return response()->json(['data' => ['sleep_pattern' => $updated->sleep_pattern]]);
    }
}
