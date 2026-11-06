<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Patients\Requests\PatientSleepPatternRules;
use App\Domains\Patients\Services\PatientService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The patient's sleep pattern on the medical history page. Also read by the case brief context.
 */
final class PhysioSleepPatternController
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PhysioRecords $records,
    ) {}

    public function update(Request $request, string $patient): JsonResponse
    {
        $record = $this->records->patient($patient, 'update');

        $validated = $request->validate(PatientSleepPatternRules::rules(), PatientSleepPatternRules::messages());
        $updated = $this->patients->updateSleepPattern($record, $validated['sleepPatternForm'] ?? null);

        return MutationResultResource::of(['sleep_pattern' => $updated->sleep_pattern]);
    }
}
