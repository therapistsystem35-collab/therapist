<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\AgenticAi\Actions\QueueCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefNotEnabledException;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Patients\Services\PatientService;
use App\Http\Controllers\Api\Physio\Concerns\ResolvesPhysioCaseContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PhysioCaseAgentBriefController extends Controller
{
    use ResolvesPhysioCaseContext;

    public function show(
        string $patient,
        string $case,
        Request $request,
        PatientService $patients,
        InjuryService $injuries,
        CaseAgentBriefRepository $briefs,
    ): JsonResponse {
        $therapistId = (int) $request->user()->getAuthIdentifier();
        $patientModel = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $caseModel = $this->resolveOwnedCase($patientModel, $case, $therapistId, $injuries);

        $brief = $briefs->findOwnedForTherapist((int) $caseModel->id, $therapistId);

        return response()->json([
            'data' => $brief ? $this->payload($brief) : null,
        ]);
    }

    public function queue(
        string $patient,
        string $case,
        Request $request,
        PatientService $patients,
        InjuryService $injuries,
        QueueCaseAgentBriefAction $action,
    ): JsonResponse {
        $therapistId = (int) $request->user()->getAuthIdentifier();
        $patientModel = $this->resolveOwnedPatient($patient, $therapistId, $patients);
        $caseModel = $this->resolveOwnedCase($patientModel, $case, $therapistId, $injuries);
        Gate::authorize('update', $caseModel);

        try {
            $brief = $action->execute(new LoadCaseAgentContextData(
                patientId: (int) $patientModel->id,
                caseId: (int) $caseModel->id,
                actingTherapistId: $therapistId,
            ));
        } catch (CaseAgentBriefNotEnabledException|CaseAgentBriefCannotGenerateException $exception) {
            throw ValidationException::withMessages([
                'brief' => [$exception->getMessage()],
            ]);
        }

        return response()->json(['data' => $this->payload($brief)], 202);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CaseAgentBrief $brief): array
    {
        return [
            'id' => EncryptedId::encode((int) $brief->id),
            'status' => $brief->status instanceof \BackedEnum
                ? $brief->status->value
                : (string) $brief->status,
            'updated_at' => $brief->updated_at?->toIso8601String(),
        ];
    }
}
