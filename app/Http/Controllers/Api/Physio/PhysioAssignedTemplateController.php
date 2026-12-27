<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Templates\Actions\FillAssignedTemplateAction;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Requests\AssignTemplateRules;
use App\Domains\Templates\Services\FormEntryService;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Data\Physio\Cases\AssignedTemplateData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * View, fill and delete the templates assigned to a case or to one of its sessions.
 * View stays open on a closed case (read-only); fill and delete are a 422 on `case` there.
 * Fill answers are `answers.field_{id}` (the SurveyJS question names); 422 errors use the same keys.
 */
final class PhysioAssignedTemplateController
{
    public function __construct(
        private readonly PhysioRecords $records,
        private readonly PhysioCaseSessionGuard $guard,
        private readonly FormEntryService $entries,
        private readonly FillAssignedTemplateAction $fill,
    ) {}

    public function showForCase(string $patient, string $case, string $entry): JsonResponse
    {
        $record = $this->records->case($patient, $case);
        $row = $this->entry($entry, 'case', (int) $record->id);

        return $this->view($row, $record);
    }

    public function fillForCase(Request $request, string $patient, string $case, string $entry): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->entry($entry, 'case', (int) $record->id);

        return $this->save($request, $row);
    }

    public function destroyForCase(string $patient, string $case, string $entry): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $row = $this->entry($entry, 'case', (int) $record->id);

        return $this->remove($row);
    }

    public function showForSession(string $patient, string $case, string $session, string $entry): JsonResponse
    {
        $record = $this->records->case($patient, $case);
        $sessionRow = $this->records->session($record, $session);
        $row = $this->entry($entry, 'session', (int) $sessionRow->id);

        return $this->view($row, $record);
    }

    public function fillForSession(Request $request, string $patient, string $case, string $session, string $entry): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $sessionRow = $this->records->session($record, $session, 'update');
        $row = $this->entry($entry, 'session', (int) $sessionRow->id);

        return $this->save($request, $row);
    }

    public function destroyForSession(string $patient, string $case, string $session, string $entry): JsonResponse
    {
        $record = $this->records->openCase($patient, $case);
        $sessionRow = $this->records->session($record, $session, 'update');
        $row = $this->entry($entry, 'session', (int) $sessionRow->id);

        return $this->remove($row);
    }

    /** The therapist's active assignment of this case or session; anything else is a 404. */
    private function entry(string $encrypted, string $context, int $targetId): FormEntry
    {
        $row = $this->entries->findOwnedActiveAssignmentForContext(
            EncryptedId::decode($encrypted),
            (int) auth()->id(),
            $context,
            $targetId,
        );
        abort_if($row === null, 404);

        return $row;
    }

    private function view(FormEntry $entry, Injury $case): JsonResponse
    {
        return new JsonResponse(['data' => AssignedTemplateData::forEntry($entry, $this->guard->isCaseClosed($case))]);
    }

    private function save(Request $request, FormEntry $entry): JsonResponse
    {
        $grids = $this->entries->visibleAnswerableFields($entry)->where('type', 'grid')
            ->map(static fn ($field) => 'answers.field_'.$field->id)->all();
        $validated = $request->validate(AssignTemplateRules::fillRules($grids));
        $errors = $this->fill->execute($entry, (int) auth()->id(), $validated['answers'] ?? [], $stored);

        if ($errors !== []) {
            throw ValidationException::withMessages(
                collect($errors)->mapWithKeys(static fn (string $message, string $name): array => [($name === '' ? 'answers' : 'answers.'.$name) => $message])->all(),
            );
        }

        return MutationResultResource::updated()->header('X-Saved-Values', (string) $stored);
    }

    private function remove(FormEntry $entry): JsonResponse
    {
        try {
            $this->entries->deleteResponse((int) $entry->id, (int) auth()->id());
        } catch (FormEntryAnswerCannotBeSavedException $exception) {
            throw ValidationException::withMessages(['template' => $exception->getMessage()]);
        }

        return MutationResultResource::deleted();
    }
}
