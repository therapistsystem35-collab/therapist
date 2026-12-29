<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\AgenticAi\Actions\CompareCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Services\CaseAgentBriefSheetQuery;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Cases\BriefDiffData;
use App\Http\Data\Physio\Cases\BriefHistoryEntryData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The brief sheet's History and "What changed" tabs: read an older brief, remove an archived one
 * (the request count is unchanged), and compare the case today with the current brief's snapshot
 * (a case that can't be loaded for it is a 422 on `brief`).
 */
final class PhysioCaseBriefHistoryController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly CaseAgentBriefRepository $briefs,
        private readonly CaseAgentBriefSheetQuery $sheet,
    ) {}

    public function show(string $patient, string $case, string $brief): JsonResponse
    {
        $record = $this->records->case($patient, $case);
        $row = $this->historyBrief($record, $brief);
        Gate::authorize('view', $row);

        return new JsonResponse(['data' => BriefHistoryEntryData::forBrief($row, $this->sheet->historyCards($row))]);
    }

    public function destroy(string $patient, string $case, string $brief): JsonResponse
    {
        $record = $this->records->case($patient, $case);
        $row = $this->historyBrief($record, $brief);
        abort_unless($row->status === CaseAgentBriefStatus::Archived, 403);
        Gate::authorize('delete', $row);
        $this->briefs->discard($row);

        return MutationResultResource::deleted();
    }

    public function diff(string $patient, string $case, CompareCaseAgentBriefAction $compare): JsonResponse
    {
        $record = $this->records->case($patient, $case);
        $therapistId = (int) auth()->id();
        $brief = $this->briefs->findOwnedRequestContext((int) $record->id, $therapistId);

        if (! $brief instanceof CaseAgentBrief) {
            return new JsonResponse(['data' => BriefDiffData::none()]);
        }

        Gate::authorize('view', $brief);
        $snapshot = is_array($brief->request_context) ? $brief->request_context : [];

        if ($snapshot === []) {
            return new JsonResponse(['data' => BriefDiffData::none()]);
        }

        try {
            $result = $compare->execute(new LoadCaseAgentContextData(
                patientId: (int) $record->patient?->id,
                caseId: (int) $record->id,
                actingTherapistId: $therapistId,
            ), $snapshot);
        } catch (CaseAgentBriefCannotGenerateException) {
            throw ValidationException::withMessages(['brief' => 'The case could not be loaded for comparison.']);
        }

        return new JsonResponse(['data' => BriefDiffData::forGroups($result->hasSnapshot, $result->groups)]);
    }

    private function historyBrief(Injury $case, string $brief): CaseAgentBrief
    {
        $row = $this->briefs->findHistoryOwnedForTherapist(EncryptedId::decode($brief), (int) $case->id, (int) auth()->id());
        abort_if($row === null, 403);

        return $row;
    }
}
