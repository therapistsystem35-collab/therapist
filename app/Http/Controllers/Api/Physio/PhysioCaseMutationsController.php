<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Support\CaseBodyAreas;
use App\Domains\Patients\Services\PatientService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use App\Http\Resources\Api\Physio\PhysioCaseOverviewResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PhysioCaseMutationsController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function update(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('update', $injury);

        $validated = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'diagnose' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'injury_type' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body_area' => ['sometimes', 'nullable', 'string', Rule::in(CaseBodyAreas::values())],
            'severity' => ['sometimes', 'nullable', 'in:mild,moderate,severe'],
            'cause' => ['sometimes', 'nullable', 'string', 'max:255'],
            'injury_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'discharge_summary' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'nullable', 'in:active,on_hold'],
        ]);

        $updated = $injuries->updateCase($injury, new UpdateCaseData(
            title: array_key_exists('title', $validated) ? $this->nullTrim($validated['title'] ?? null) : $injury->title,
            diagnose: array_key_exists('diagnose', $validated) ? $this->nullTrim($validated['diagnose'] ?? null) : $injury->diagnose,
            injuryType: array_key_exists('injury_type', $validated) ? $this->nullTrim($validated['injury_type'] ?? null) : $injury->injury_type,
            bodyArea: array_key_exists('body_area', $validated) ? $this->nullTrim($validated['body_area'] ?? null) : $injury->body_area,
            severity: array_key_exists('severity', $validated) ? $this->nullTrim($validated['severity'] ?? null) : $injury->severity,
            cause: array_key_exists('cause', $validated) ? $this->nullTrim($validated['cause'] ?? null) : $injury->cause,
            injuryDate: array_key_exists('injury_date', $validated)
                ? $this->nullTrim($validated['injury_date'] ?? null)
                : ($injury->injury_date?->format('Y-m-d')),
            notes: array_key_exists('notes', $validated) ? $this->nullTrim($validated['notes'] ?? null) : $injury->notes,
            status: array_key_exists('status', $validated) ? $this->nullTrim($validated['status'] ?? null) : $injury->status,
            endDate: $injury->end_date?->format('Y-m-d'),
            dischargeSummary: array_key_exists('discharge_summary', $validated)
                ? $this->nullTrim($validated['discharge_summary'] ?? null)
                : $injury->discharge_summary,
        ));

        return response()->json(['data' => (new PhysioCaseOverviewResource($updated))->resolve()]);
    }

    public function close(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('close', $injury);

        $validated = $request->validate([
            'end_date' => ['required', 'date'],
        ]);

        $updated = $injuries->updateCase($injury, new UpdateCaseData(
            title: $injury->title,
            diagnose: $injury->diagnose,
            injuryType: $injury->injury_type,
            bodyArea: $injury->body_area,
            severity: $injury->severity,
            cause: $injury->cause,
            injuryDate: $injury->injury_date?->format('Y-m-d'),
            notes: $injury->notes,
            status: 'closed',
            endDate: (string) $validated['end_date'],
            dischargeSummary: $injury->discharge_summary,
        ));

        return response()->json(['data' => (new PhysioCaseOverviewResource($updated))->resolve()]);
    }

    public function reopen(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('reopen', $injury);

        $updated = $injuries->updateCase($injury, new UpdateCaseData(
            title: $injury->title,
            diagnose: $injury->diagnose,
            injuryType: $injury->injury_type,
            bodyArea: $injury->body_area,
            severity: $injury->severity,
            cause: $injury->cause,
            injuryDate: $injury->injury_date?->format('Y-m-d'),
            notes: $injury->notes,
            status: 'active',
            endDate: null,
            dischargeSummary: $injury->discharge_summary,
        ));

        return response()->json(['data' => (new PhysioCaseOverviewResource($updated))->resolve()]);
    }

    public function destroy(
        Request $request,
        string $patient,
        string $case,
        PatientService $patients,
        InjuryService $injuries,
        DeleteCaseAction $deleteCase,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $ownedPatient = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $injury = $this->resolveOwnedCase($ownedPatient, $case, $therapistId, $injuries);
        Gate::authorize('delete', $injury);

        $request->validate([
            'confirm' => ['required', 'in:DELETE'],
        ]);

        $deleteCase->execute((int) $injury->id);

        return response()->json(['ok' => true]);
    }

    private function nullTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
