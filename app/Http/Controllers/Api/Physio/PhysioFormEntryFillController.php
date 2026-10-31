<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PhysioFormEntryFillController extends Controller
{
    public function show(
        Request $request,
        string $entry,
        FormEntryService $formEntries,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $entryId = SpaEncryptedId::decodeOrAbort($entry);
        $model = $formEntries->findOwnedAssignment($entryId, $therapistId);
        abort_if($model === null, 404);

        $model = $formEntries->findWithAnswers((int) $model->id) ?? $model;
        $this->authorizeFillContext($model, viewOnly: true);

        $fields = $formEntries->draftFieldArrays($model);
        $fillAnswers = $formEntries->decodedFillAnswers($model);
        $mapper = new SurveyJsTemplateMapper;
        $caseClosed = $this->isContextClosed($model);

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $model->id),
                'name' => $formEntries->entryDisplayName($model),
                'status_label' => $formEntries->entryStatusLabel($model),
                'filled_at' => $model->filled_at?->toIso8601String(),
                'readonly' => $caseClosed,
                'survey_schema' => $mapper->fromDraftFields($fields, $formEntries->entryDisplayName($model)),
                'survey_data' => $mapper->surveyDataFromFillAnswers($fields, $fillAnswers),
            ],
        ]);
    }

    public function save(
        Request $request,
        string $entry,
        FormEntryService $formEntries,
        PhysioCaseSessionGuard $guard,
    ): JsonResponse {
        $therapistId = (int) $request->user()?->getAuthIdentifier();
        $entryId = SpaEncryptedId::decodeOrAbort($entry);
        $model = $formEntries->findOwnedAssignment($entryId, $therapistId);
        abort_if($model === null, 404);

        $model = $formEntries->findWithAnswers((int) $model->id) ?? $model;
        $this->authorizeFillContext($model, viewOnly: false);
        $this->assertOpenForWrite($model, $guard);

        $validated = $request->validate([
            'answers' => ['required', 'array'],
        ]);

        /** @var array<string, mixed> $answers */
        $answers = $validated['answers'];
        $fields = $formEntries->draftFieldArrays($model);
        $mapper = new SurveyJsTemplateMapper;
        $fieldErrors = [];

        foreach ($fields as $index => $field) {
            $fieldId = (int) ($field['id'] ?? 0);
            if ($fieldId <= 0) {
                continue;
            }

            $templateField = $model->template?->fields->firstWhere('id', $fieldId);
            if ($templateField === null || $formEntries->fieldIsReadOnlyOnEntry($model, $templateField)) {
                continue;
            }

            $questionName = $mapper->questionName($index, $field);
            if (! array_key_exists($questionName, $answers) && ! array_key_exists((string) $fieldId, $answers)) {
                continue;
            }

            $raw = $answers[$questionName] ?? $answers[(string) $fieldId] ?? '';
            $serialized = $formEntries->serializeFillAnswerValue($model, $fieldId, $raw);

            try {
                $formEntries->saveAnswer(new SaveFormEntryAnswerData(
                    formEntryId: (int) $model->id,
                    templateFieldId: $fieldId,
                    value: $serialized,
                    therapistUserId: $therapistId,
                ));
            } catch (FormEntryAnswerCannotBeSavedException $exception) {
                $fieldErrors[$questionName] = [$exception->getMessage()];
            }
        }

        if ($fieldErrors !== []) {
            throw ValidationException::withMessages($fieldErrors);
        }

        $fresh = $formEntries->findWithAnswers((int) $model->id) ?? $model;
        $freshFields = $formEntries->draftFieldArrays($fresh);
        $freshAnswers = $formEntries->decodedFillAnswers($fresh);

        return response()->json([
            'data' => [
                'id' => EncryptedId::encode((int) $fresh->id),
                'name' => $formEntries->entryDisplayName($fresh),
                'status_label' => $formEntries->entryStatusLabel($fresh),
                'filled_at' => $fresh->filled_at?->toIso8601String(),
                'readonly' => false,
                'survey_schema' => $mapper->fromDraftFields($freshFields, $formEntries->entryDisplayName($fresh)),
                'survey_data' => $mapper->surveyDataFromFillAnswers($freshFields, $freshAnswers),
            ],
        ]);
    }

    private function authorizeFillContext(FormEntry $entry, bool $viewOnly): void
    {
        if ($entry->injury_id !== null) {
            $injury = Injury::query()->findOrFail((int) $entry->injury_id);
            Gate::authorize($viewOnly ? 'view' : 'update', $injury);

            return;
        }

        if ($entry->session_id !== null) {
            $session = WorkoutSession::query()->findOrFail((int) $entry->session_id);
            Gate::authorize($viewOnly ? 'view' : 'update', $session);

            return;
        }

        abort(403, 'Form entry is missing case or session context.');
    }

    private function assertOpenForWrite(FormEntry $entry, PhysioCaseSessionGuard $guard): void
    {
        if ($entry->injury_id !== null) {
            $injury = Injury::query()->findOrFail((int) $entry->injury_id);
            try {
                $guard->assertCaseOpen($injury);
            } catch (\App\Domains\Injuries\Exceptions\InvalidCaseStateException $exception) {
                throw ValidationException::withMessages([
                    'case' => [$exception->getMessage()],
                ]);
            }

            return;
        }

        if ($entry->session_id !== null) {
            $session = WorkoutSession::query()->with('injury')->findOrFail((int) $entry->session_id);
            $injury = $session->injury;
            if ($injury !== null) {
                try {
                    $guard->assertCaseOpen($injury);
                } catch (\App\Domains\Injuries\Exceptions\InvalidCaseStateException $exception) {
                    throw ValidationException::withMessages([
                        'case' => [$exception->getMessage()],
                    ]);
                }
            }
        }
    }

    private function isContextClosed(FormEntry $entry): bool
    {
        if ($entry->injury_id !== null) {
            $injury = Injury::query()->find((int) $entry->injury_id);

            return $injury !== null && (string) $injury->status === 'closed';
        }

        if ($entry->session_id !== null) {
            $session = WorkoutSession::query()->with('injury')->find((int) $entry->session_id);

            return $session?->injury !== null && (string) $session->injury->status === 'closed';
        }

        return false;
    }
}
