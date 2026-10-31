<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Patients\Requests\PatientSleepPatternRules;
use App\Domains\Patients\Services\PatientService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioMedicalHistorySleepController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function __invoke(
        Request $request,
        string $patient,
        PatientService $patients,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $owned = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        Gate::authorize('update', $owned);

        $validated = $request->validate(
            ['sleep_pattern' => PatientSleepPatternRules::rules()['sleepPatternForm']],
            ['sleep_pattern.max' => PatientSleepPatternRules::messages()['sleepPatternForm.max']],
        );

        $sleep = $validated['sleep_pattern'] ?? null;
        $sleep = is_string($sleep) ? trim($sleep) : null;
        $sleep = $sleep === '' ? null : $sleep;

        $updated = $patients->updateSleepPattern($owned, $sleep);

        return response()->json([
            'data' => [
                'sleep_pattern' => $updated->sleep_pattern !== null ? (string) $updated->sleep_pattern : null,
            ],
        ]);
    }
}
