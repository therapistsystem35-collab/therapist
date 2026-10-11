<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplatePublicationStatus;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Exceptions\FormEntryCannotBeUpdatedException;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Repositories\FormEntryRepository;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class FormEntryService
{
    public function __construct(
        private readonly FormEntryRepository $formEntryRepository,
        private readonly TemplateService $templateService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function listForCase(int $injuryId): Collection
    {
        return $this->formEntryRepository->listForCase($injuryId);
    }

    public function listForSession(int $sessionId): Collection
    {
        return $this->formEntryRepository->listForSession($sessionId);
    }

    public function listFilledWithAnswersForCase(int $injuryId, ?int $limit = null): Collection
    {
        return $this->formEntryRepository->listFilledWithAnswersForCase($injuryId, $limit);
    }

    /**
     * @param  list<int>  $sessionIds
     */
    public function listFilledWithAnswersForSessions(array $sessionIds): Collection
    {
        return $this->formEntryRepository->listFilledWithAnswersForSessions($sessionIds);
    }

    /**
     * @return array{
     *     entry_id: int,
     *     template_id: int,
     *     template_name: string,
     *     template_type: string,
     *     assigned_at: string|null,
     *     filled_at: string|null,
     *     answers: list<array{field_id: int, field_key: string, label: string, type: string, value: string|array<int, string>|array<string, array<string, string>>}>
     * }
     */
    public function exportFilledEntryForAgent(FormEntry $entry): array
    {
        $answers = [];

        foreach ($this->visibleAnswerableFields($entry) as $field) {
            $answers[] = [
                'field_id' => (int) $field->id,
                'field_key' => (string) $field->field_key,
                'label' => (string) $field->label,
                'type' => (string) $field->type,
                'value' => $this->decodedAnswerValue($entry, $field),
            ];
        }

        $templateType = $entry->template?->type;

        return [
            'entry_id' => (int) $entry->id,
            'template_id' => (int) $entry->template_id,
            'template_name' => (string) ($entry->template?->name ?? ''),
            'template_type' => $templateType instanceof TemplateType
                ? $templateType->value
                : (string) ($templateType ?? ''),
            'assigned_at' => $entry->assigned_at?->toIso8601String(),
            'filled_at' => $entry->filled_at?->toIso8601String(),
            'answers' => $answers,
        ];
    }

    public function findOwnedAssignment(int $entryId, int $therapistId): ?FormEntry
    {
        return $this->formEntryRepository->findOwnedAssignment($entryId, $therapistId);
    }

    public function findWithAnswers(int $entryId): ?FormEntry
    {
        return $this->formEntryRepository->findWithAnswers($entryId);
    }

    /**
     * Resolve an active assignment owned by the therapist and scoped to a case or session.
     */
    public function findOwnedActiveAssignmentForContext(
        int $entryId,
        int $therapistId,
        string $context,
        int $targetId,
    ): ?FormEntry {
        $entry = $this->findWithAnswers($entryId);

        if ($entry === null || ! $entry->isActive()) {
            return null;
        }

        if ((int) $entry->therapist_id !== $therapistId) {
            return null;
        }

        if ($context === 'case') {
            if ((int) $entry->injury_id !== $targetId || $entry->session_id !== null) {
                return null;
            }
        } elseif ((int) $entry->session_id !== $targetId || $entry->injury_id !== null) {
            return null;
        }

        return $entry;
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function activeFields(FormEntry $entry): Collection
    {
        return $entry->template?->fields
            ->filter(static fn (TemplateField $field): bool => $field->archived_at === null)
            ->sortBy('order_indx')
            ->values() ?? new Collection;
    }

    /**
     * Fields to show for this entry: every active field, plus a deactivated
     * field when this entry still has an answer for it.
     *
     * @return Collection<int, TemplateField>
     */
    public function visibleFields(FormEntry $entry): Collection
    {
        $fields = $entry->template?->fields;

        if ($fields === null) {
            return new Collection;
        }

        $answeredOnEntry = $this->answeredFieldIdsOnEntry($entry);

        return $fields
            ->filter(function (TemplateField $field) use ($answeredOnEntry): bool {
                if ($field->archived_at === null) {
                    return true;
                }

                return isset($answeredOnEntry[(int) $field->id]);
            })
            ->sortBy('order_indx')
            ->values();
    }

    public function fieldIsReadOnlyOnEntry(FormEntry $entry, TemplateField $field): bool
    {
        if ($field->archived_at !== null) {
            return true;
        }

        return isset($this->answeredFieldIdsOnEntry($entry)[(int) $field->id]);
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function answerableFields(FormEntry $entry): Collection
    {
        return $this->activeFields($entry)
            ->filter(fn (TemplateField $field): bool => $this->fieldIsAnswerable($field))
            ->values();
    }

    /**
     * Answerable fields a viewer of this entry must show, including a
     * deactivated question this entry already answered.
     *
     * @return Collection<int, TemplateField>
     */
    public function visibleAnswerableFields(FormEntry $entry): Collection
    {
        return $this->visibleFields($entry)
            ->filter(fn (TemplateField $field): bool => $this->fieldIsAnswerable($field))
            ->values();
    }

    private function fieldIsAnswerable(TemplateField $field): bool
    {
        $type = TemplateFieldType::tryFrom($field->type);

        return $type !== null && $type->isAnswerable();
    }

    public function fieldByKey(FormEntry $entry, string $fieldKey): ?TemplateField
    {
        return $this->visibleFields($entry)
            ->first(static fn (TemplateField $field): bool => (string) $field->field_key === $fieldKey);
    }

    /**
     * @return string|array<int, string>|array<string, array<string, string>>
     */
    public function decodedAnswerValue(FormEntry $entry, TemplateField $field): string|array
    {
        $answer = $entry->answers->firstWhere('template_field_id', (int) $field->id);
        $rawValue = (string) ($answer?->value ?? '');

        if ($field->type === TemplateFieldType::Multiselect->value) {
            return $this->decodeMultiselectValue($rawValue);
        }

        if ($field->type === TemplateFieldType::Grid->value) {
            return $this->decodeGridValue($rawValue);
        }

        return $rawValue;
    }

    /**
     * @return array<int, string|array<int, string>|array<string, array<string, string>>>
     */
    public function decodedFillAnswers(FormEntry $entry): array
    {
        $answers = [];

        foreach ($this->visibleFields($entry) as $field) {
            $type = TemplateFieldType::tryFrom($field->type);

            if ($type === null || ! $type->isAnswerable()) {
                continue;
            }

            $fieldId = (int) $field->id;
            $answers[$fieldId] = $this->decodedAnswerValue($entry, $field);
        }

        return $answers;
    }

    public function serializeFillAnswerValue(FormEntry $entry, int $fieldId, mixed $value): string
    {
        $field = $entry->template?->fields->firstWhere('id', $fieldId);

        if ($field !== null && $field->type === TemplateFieldType::Multiselect->value) {
            if (! is_array($value)) {
                return (string) ($value ?? '');
            }

            $selected = array_values(array_filter(
                array_map(static fn ($item): string => (string) $item, $value),
                static fn (string $item): bool => $item !== '',
            ));

            return json_encode($selected, JSON_THROW_ON_ERROR);
        }

        if ($field !== null && $field->type === TemplateFieldType::Grid->value) {
            if (! is_array($value)) {
                return (string) ($value ?? '');
            }

            return json_encode($value, JSON_THROW_ON_ERROR);
        }

        return (string) ($value ?? '');
    }

    /**
     * @return list<array{id: int, label: string, type: string, required: bool, option_json: array<string, mixed>|null}>
     */
    public function draftFieldArrays(FormEntry $entry): array
    {
        return $this->visibleFields($entry)
            ->map(static fn (TemplateField $field): array => [
                'id' => (int) $field->id,
                'label' => (string) $field->label,
                'type' => (string) $field->type,
                'required' => (bool) $field->required,
                'option_json' => is_array($field->option_json) ? $field->option_json : null,
            ])
            ->values()
            ->all();
    }

    public function entryDisplayName(FormEntry $entry): string
    {
        $name = trim((string) ($entry->template?->name ?? ''));

        return $name !== '' ? $name : 'Deleted template';
    }

    public function entryStatusLabel(FormEntry $entry): string
    {
        return $entry->filled_at === null
            ? 'Not yet filled'
            : 'Last filled '.$entry->filled_at->format('M d, Y g:i A');
    }

    public function entryPreviewText(FormEntry $entry): string
    {
        if ($entry->filled_at === null) {
            return 'Not yet filled';
        }

        $firstAnswer = $entry->answers
            ->first(static fn ($answer): bool => filled($answer->value));

        if ($firstAnswer === null) {
            return 'Filled '.$entry->filled_at->format('M d, Y');
        }

        $label = trim((string) ($firstAnswer->templateField?->label ?? ''));
        $field = $entry->template?->fields->firstWhere('id', (int) $firstAnswer->template_field_id);
        $value = $field !== null
            ? $this->previewAnswerSnippet($field, (string) $firstAnswer->value)
            : (string) $firstAnswer->value;

        if ($label === '') {
            return $value;
        }

        return Str::limit($label.': '.$value, 60);
    }

    /**
     * @return array<int, true>
     */
    private function answeredFieldIdsOnEntry(FormEntry $entry): array
    {
        $ids = $entry->relationLoaded('answers')
            ? $entry->answers->pluck('template_field_id')
            : FormAnswer::query()->where('form_entry_id', (int) $entry->id)->pluck('template_field_id');

        $lookup = [];

        foreach ($ids as $id) {
            $lookup[(int) $id] = true;
        }

        return $lookup;
    }

    private function previewAnswerSnippet(TemplateField $field, string $rawValue): string
    {
        if ($rawValue === '') {
            return $rawValue;
        }

        $fieldType = TemplateFieldType::tryFrom((string) $field->type);

        return match ($fieldType) {
            TemplateFieldType::Boolean => $rawValue === '1' ? 'Yes' : ($rawValue === '0' ? 'No' : $rawValue),
            TemplateFieldType::Multiselect => implode(', ', $this->decodeMultiselectValue($rawValue)),
            default => $rawValue,
        };
    }

    public function assignToCase(AssignTemplateToCaseData $data): FormEntry
    {
        $template = $this->resolveAssignableTemplate($data->templateId, $data->therapistUserId);

        if (! $template->applies_to_case) {
            throw TemplateCannotBeAssignedException::contextMismatch('case');
        }

        $injury = Injury::query()->find($data->injuryId);

        if ($injury === null || (int) $injury->therapist_id !== $data->therapistUserId) {
            throw TemplateCannotBeAssignedException::caseNotOwned();
        }

        $this->assertRepeatAllowed($template, $data->injuryId, null);

        $assignedAt = now();

        return $this->formEntryRepository->createAssignment([
            'template_id' => $data->templateId,
            'injury_id' => $data->injuryId,
            'session_id' => null,
            'patient_user_id' => (int) $injury->user_id,
            'therapist_id' => $data->therapistUserId,
            'assigned_at' => $assignedAt,
            'filled_at' => null,
        ]);
    }

    public function assignToSession(AssignTemplateToSessionData $data): FormEntry
    {
        $template = $this->resolveAssignableTemplate($data->templateId, $data->therapistUserId);

        if (! $template->applies_to_session) {
            throw TemplateCannotBeAssignedException::contextMismatch('session');
        }

        $session = WorkoutSession::query()->with('injury')->find($data->sessionId);

        if ($session === null || (int) $session->therapist_id !== $data->therapistUserId) {
            throw TemplateCannotBeAssignedException::sessionNotOwned();
        }

        $this->assertRepeatAllowed($template, null, $data->sessionId);

        $assignedAt = now();

        return $this->formEntryRepository->createAssignment([
            'template_id' => $data->templateId,
            'session_id' => $data->sessionId,
            'injury_id' => null,
            'patient_user_id' => (int) $session->injury->user_id,
            'therapist_id' => $data->therapistUserId,
            'assigned_at' => $assignedAt,
            'filled_at' => null,
        ]);
    }

    public function saveAnswer(SaveFormEntryAnswerData $data): FormAnswer
    {
        $entry = $this->writableEntry($data->formEntryId, $data->therapistUserId);

        $field = $entry->template?->fields
            ->firstWhere('id', $data->templateFieldId);

        if ($field === null) {
            throw FormEntryAnswerCannotBeSavedException::fieldNotOnTemplate();
        }

        $alreadyAnswered = FormAnswer::query()
            ->where('form_entry_id', (int) $entry->id)
            ->where('template_field_id', (int) $field->id)
            ->exists();

        if ($alreadyAnswered) {
            throw FormEntryAnswerCannotBeSavedException::alreadyAnswered();
        }

        if ($field->archived_at !== null) {
            throw FormEntryAnswerCannotBeSavedException::deactivatedField();
        }

        $fieldType = TemplateFieldType::tryFrom($field->type);

        if ($fieldType === null || ! $fieldType->isAnswerable()) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" cannot be saved.', $field->label),
            );
        }

        TemplateAnswerValidator::assert(
            $fieldType,
            (bool) $field->required,
            (string) $field->label,
            is_array($field->option_json) ? $field->option_json : null,
            $data->value,
        );

        $answer = $this->formEntryRepository->upsertAnswer(
            (int) $entry->id,
            $data->templateFieldId,
            $data->value,
        );

        $this->formEntryRepository->touchFilledAt((int) $entry->id);

        return $answer;
    }

    public function deleteAnswer(int $formEntryId, int $templateFieldId, int $therapistUserId): void
    {
        $entry = $this->writableEntry($formEntryId, $therapistUserId);
        $answer = FormAnswer::query()
            ->where('form_entry_id', (int) $entry->id)
            ->where('template_field_id', $templateFieldId)
            ->first();

        if ($answer === null) {
            throw FormEntryAnswerCannotBeSavedException::fieldNotOnTemplate();
        }

        $this->auditLogService->log(
            'template.answer.deleted',
            $entry,
            $therapistUserId,
            [
                'form_answer_id' => (int) $answer->id,
                'template_field_id' => $templateFieldId,
            ],
            [],
        );

        $this->formEntryRepository->deleteAnswer((int) $entry->id, $templateFieldId);

        $stillAnswered = FormAnswer::query()->where('form_entry_id', (int) $entry->id)->exists();

        if (! $stillAnswered) {
            $this->formEntryRepository->clearFilledAt((int) $entry->id);
        }
    }

    public function deleteResponse(int $formEntryId, int $therapistUserId): void
    {
        $entry = $this->writableEntry($formEntryId, $therapistUserId);
        $oldValues = $this->assignmentAuditValues($entry);

        $this->auditLogService->log(
            'template.response.deleted',
            $entry,
            $therapistUserId,
            $oldValues,
            [],
        );

        $this->formEntryRepository->deleteEntry($entry);
    }

    public function listCaseUsagesForTemplate(int $templateId, int $therapistId): Collection
    {
        return $this->formEntryRepository->listCaseUsagesForTemplate($templateId, $therapistId);
    }

    public function countCaseUsagesForTemplate(int $templateId, int $therapistId): int
    {
        return $this->formEntryRepository->countCaseUsagesForTemplate($templateId, $therapistId);
    }

    public function setAssignmentActive(int $entryId, int $therapistId, bool $active): FormEntry
    {
        $entry = $this->formEntryRepository->findOwnedAssignment($entryId, $therapistId);

        if ($entry === null) {
            throw FormEntryCannotBeUpdatedException::notOwned();
        }

        return $this->persistAssignmentActiveState($entry, $therapistId, $active);
    }

    public function setCaseUsageActive(int $entryId, int $templateId, int $therapistId, bool $active): FormEntry
    {
        $entry = $this->formEntryRepository->findCaseUsageForTemplate($entryId, $templateId, $therapistId);

        if ($entry === null) {
            throw FormEntryCannotBeUpdatedException::notOwned();
        }

        return $this->persistAssignmentActiveState($entry, $therapistId, $active);
    }

    public function findCaseUsageForTemplate(int $entryId, int $templateId, int $therapistId): ?FormEntry
    {
        return $this->formEntryRepository->findCaseUsageForTemplate($entryId, $templateId, $therapistId);
    }

    /**
     * @return list<string>
     */
    public function decodeMultiselectValue(string $value): array
    {
        return TemplateAnswerValidator::decodeMultiselectValue($value);
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function decodeGridValue(string $value): array
    {
        return TemplateAnswerValidator::decodeGridValue($value);
    }

    /**
     * @return array{rows: list<array{key: string, label: string}>, columns: list<array{key: string, label: string}>, input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public function normalizeGridConfig(TemplateField $field): array
    {
        return TemplateAnswerValidator::normalizeGridConfig(
            is_array($field->option_json) ? $field->option_json : null,
        );
    }

    /**
     * @return array{min: int, max: int, step: int}
     */
    public function normalizeScaleConfig(TemplateField $field): array
    {
        return TemplateAnswerValidator::normalizeScaleConfig(
            is_array($field->option_json) ? $field->option_json : null,
        );
    }

    /**
     * @return list<string>
     */
    public function normalizeSelectOptions(TemplateField $field): array
    {
        return TemplateAnswerValidator::normalizeSelectOptions(
            is_array($field->option_json) ? $field->option_json : null,
        );
    }

    /**
     * Human-readable rendering of a stored answer value, for read-only
     * surfaces (PDF exports, previews) that must not display raw JSON.
     */
    public function displayValue(TemplateField $field, string $rawValue): string
    {
        $fieldType = TemplateFieldType::tryFrom($field->type);

        return match ($fieldType) {
            TemplateFieldType::Boolean => match ($rawValue) {
                '1' => 'Yes',
                '0' => 'No',
                default => '—',
            },
            TemplateFieldType::Multiselect => $rawValue !== ''
                ? implode(', ', $this->decodeMultiselectValue($rawValue))
                : '—',
            TemplateFieldType::Grid => $this->displayGridValue($field, $rawValue),
            default => $rawValue !== '' ? $rawValue : '—',
        };
    }

    private function displayGridValue(TemplateField $field, string $rawValue): string
    {
        $decoded = $this->decodeGridValue($rawValue);

        if ($decoded === []) {
            return '—';
        }

        $config = $this->normalizeGridConfig($field);
        $rowLabels = array_column($config['rows'], 'label', 'key');
        $columnLabels = array_column($config['columns'], 'label', 'key');
        $suffix = $config['input']['suffix'] ?? '';

        $rowSummaries = [];

        foreach ($decoded as $rowKey => $cells) {
            $cellSummaries = [];

            foreach ($cells as $columnKey => $cellValue) {
                if ($cellValue === '') {
                    continue;
                }

                $columnLabel = $columnLabels[$columnKey] ?? (string) $columnKey;
                $cellSummaries[] = sprintf('%s %s%s', $columnLabel, $cellValue, $suffix);
            }

            if ($cellSummaries !== []) {
                $rowLabel = $rowLabels[$rowKey] ?? (string) $rowKey;
                $rowSummaries[] = sprintf('%s: %s', $rowLabel, implode(' / ', $cellSummaries));
            }
        }

        return $rowSummaries !== [] ? implode('; ', $rowSummaries) : '—';
    }

    private function writableEntry(int $formEntryId, int $therapistUserId): FormEntry
    {
        $entry = FormEntry::query()
            ->with(['template.fields'])
            ->find($formEntryId);

        if ($entry === null) {
            throw FormEntryAnswerCannotBeSavedException::entryNotFound();
        }

        if ((int) $entry->therapist_id !== $therapistUserId) {
            throw FormEntryAnswerCannotBeSavedException::notOwned();
        }

        if ($entry->injury_id !== null) {
            $injury = Injury::query()->find((int) $entry->injury_id);
            if ($injury === null || (int) $injury->therapist_id !== $therapistUserId) {
                throw FormEntryAnswerCannotBeSavedException::notOwned();
            }

            $templateName = $entry->template?->name;

            if (
                $templateName !== null
                && in_array($templateName, PhysicalExamSystemTemplates::names(), true)
                && CaseMutationGuard::isClosed($injury)
            ) {
                throw FormEntryAnswerCannotBeSavedException::closedCase();
            }
        }

        if ($entry->session_id !== null) {
            $session = WorkoutSession::query()->find((int) $entry->session_id);
            if ($session === null || (int) $session->therapist_id !== $therapistUserId) {
                throw FormEntryAnswerCannotBeSavedException::notOwned();
            }
        }

        return $entry;
    }

    private function assertRepeatAllowed(Template $template, ?int $injuryId, ?int $sessionId): void
    {
        if ($template->allows_repeat) {
            return;
        }

        if ($this->formEntryRepository->hasActiveAssignment((int) $template->id, $injuryId, $sessionId)) {
            throw TemplateCannotBeAssignedException::repeatNotAllowed();
        }
    }

    private function resolveAssignableTemplate(int $templateId, int $therapistUserId): Template
    {
        $template = $this->templateService->findVisibleToTherapist($templateId, $therapistUserId);

        if ($template === null) {
            throw TemplateCannotBeAssignedException::templateNotFound();
        }

        if (! $this->templateService->isActiveForTherapist($template, $therapistUserId)) {
            throw TemplateCannotBeAssignedException::inactive();
        }

        if ($template->status !== TemplatePublicationStatus::Published) {
            throw TemplateCannotBeAssignedException::unpublished();
        }

        return $template;
    }

    private function persistAssignmentActiveState(FormEntry $entry, int $therapistId, bool $active): FormEntry
    {
        $oldValues = $this->assignmentAuditValues($entry);
        $updated = $this->formEntryRepository->setActive($entry, $active);

        $this->auditLogService->log(
            $active ? 'template.assignment.reactivated' : 'template.assignment.unassigned',
            $updated,
            $therapistId,
            $oldValues,
            $this->assignmentAuditValues($updated),
        );

        return $updated;
    }

    public function countForPatientUser(int $patientUserId): int
    {
        return $this->formEntryRepository->countForPatientUser($patientUserId);
    }

    /**
     * @return array<string, mixed>
     */
    private function assignmentAuditValues(FormEntry $entry): array
    {
        return [
            'template_id' => $entry->template_id !== null ? (int) $entry->template_id : null,
            'patient_user_id' => $entry->patient_user_id !== null ? (int) $entry->patient_user_id : null,
            'injury_id' => $entry->injury_id !== null ? (int) $entry->injury_id : null,
            'session_id' => $entry->session_id !== null ? (int) $entry->session_id : null,
            'therapist_id' => $entry->therapist_id !== null ? (int) $entry->therapist_id : null,
            'assigned_at' => $entry->assigned_at?->toAtomString(),
            'filled_at' => $entry->filled_at?->toAtomString(),
            'is_active' => (bool) $entry->is_active,
        ];
    }
}
