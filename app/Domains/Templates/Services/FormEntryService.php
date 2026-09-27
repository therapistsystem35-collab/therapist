<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Exceptions\FormEntryCannotBeUpdatedException;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use Illuminate\Database\Eloquent\Collection;

class FormEntryService implements IFormEntryService
{
    public function __construct(
        private readonly IFormEntryRepository $formEntryRepository,
        private readonly ITemplateService $templateService,
        private readonly IAuditLogService $auditLogService,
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

        foreach ($this->answerableFields($entry) as $field) {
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
        $entry = FormEntry::query()
            ->with(['template.fields'])
            ->find($data->formEntryId);

        if ($entry === null) {
            throw FormEntryAnswerCannotBeSavedException::entryNotFound();
        }

        if ((int) $entry->therapist_id !== $data->therapistUserId) {
            throw FormEntryAnswerCannotBeSavedException::notOwned();
        }

        if ($entry->injury_id !== null) {
            $injury = Injury::query()->find((int) $entry->injury_id);
            if ($injury === null || (int) $injury->therapist_id !== $data->therapistUserId) {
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
            if ($session === null || (int) $session->therapist_id !== $data->therapistUserId) {
                throw FormEntryAnswerCannotBeSavedException::notOwned();
            }
        }

        $field = $entry->template?->fields
            ->firstWhere('id', $data->templateFieldId);

        if ($field === null) {
            throw FormEntryAnswerCannotBeSavedException::fieldNotOnTemplate();
        }

        if ($field->archived_at !== null) {
            throw FormEntryAnswerCannotBeSavedException::archivedField();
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

    public function listCaseUsagesForTemplate(int $templateId, int $therapistId): Collection
    {
        return $this->formEntryRepository->listCaseUsagesForTemplate($templateId, $therapistId);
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

    private function resolveAssignableTemplate(int $templateId, int $therapistUserId): Template
    {
        $template = $this->templateService->findVisibleToTherapist($templateId, $therapistUserId);

        if ($template === null) {
            throw TemplateCannotBeAssignedException::templateNotFound();
        }

        if (! $this->templateService->isActiveForTherapist($template, $therapistUserId)) {
            throw TemplateCannotBeAssignedException::inactive();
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
