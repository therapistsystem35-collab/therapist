<?php

declare(strict_types=1);

namespace App\Domains\Templates\Services;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateLevel;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Exceptions\FormEntryCannotBeUpdatedException;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Interface\Repositories\IFormEntryRepository;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

class FormEntryService implements IFormEntryService
{
    public function __construct(
        private readonly IFormEntryRepository $formEntryRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function listForPatient(int $patientUserId): Collection
    {
        return $this->formEntryRepository->listForPatient($patientUserId);
    }

    public function listForCase(int $injuryId): Collection
    {
        return $this->formEntryRepository->listForCase($injuryId);
    }

    public function listForSession(int $sessionId): Collection
    {
        return $this->formEntryRepository->listForSession($sessionId);
    }

    public function findOwnedAssignment(int $entryId, int $therapistId): ?FormEntry
    {
        return $this->formEntryRepository->findOwnedAssignment($entryId, $therapistId);
    }

    public function findWithAnswers(int $entryId): ?FormEntry
    {
        return $this->formEntryRepository->findWithAnswers($entryId);
    }

    public function createEntry(CreateFormEntryData $data): FormEntry
    {
        if ($data->injuryId !== null || $data->sessionId !== null) {
            throw new LogicException(
                'createEntry() is patient-level only; use assignToCase() or assignToSession() for case/session assignments.',
            );
        }

        $assignedAt = now();

        return $this->formEntryRepository->createWithAnswers(
            [
                'template_id' => $data->templateId,
                'therapist_id' => $data->therapistId,
                'patient_user_id' => $data->patientUserId,
                'injury_id' => null,
                'session_id' => null,
                'assigned_at' => $assignedAt,
                'filled_at' => $assignedAt,
            ],
            $data->answers,
        );
    }

    public function assignToCase(AssignTemplateToCaseData $data): FormEntry
    {
        $template = Template::query()->find($data->templateId);

        if ($template === null) {
            throw TemplateCannotBeAssignedException::templateNotFound();
        }

        if (! $template->is_active) {
            throw TemplateCannotBeAssignedException::inactive();
        }

        if ($template->level !== TemplateLevel::Case) {
            throw TemplateCannotBeAssignedException::levelMismatch(TemplateLevel::Case, $template->level);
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
        $template = Template::query()->find($data->templateId);

        if ($template === null) {
            throw TemplateCannotBeAssignedException::templateNotFound();
        }

        if (! $template->is_active) {
            throw TemplateCannotBeAssignedException::inactive();
        }

        if ($template->level !== TemplateLevel::Session) {
            throw TemplateCannotBeAssignedException::levelMismatch(TemplateLevel::Session, $template->level);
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

        $this->validateAnswerValue($field, $fieldType, $data->value);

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

    private function validateAnswerValue(TemplateField $field, TemplateFieldType $fieldType, string $value): void
    {
        if ($fieldType === TemplateFieldType::Multiselect) {
            $this->validateMultiselectValue($field, $value);

            return;
        }

        if ($fieldType === TemplateFieldType::Grid) {
            $this->validateGridValue($field, $value);

            return;
        }

        if ($value === '') {
            if ($field->required) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" is required.', $field->label),
                );
            }

            return;
        }

        match ($fieldType) {
            TemplateFieldType::Number => $this->validateNumberValue($field, $value),
            TemplateFieldType::Scale => $this->validateScaleValue($field, $value),
            TemplateFieldType::Date => $this->validateDateValue($field, $value),
            TemplateFieldType::Boolean => $this->validateBooleanValue($field, $value),
            TemplateFieldType::Select => $this->validateSelectValue($field, $value),
            TemplateFieldType::Text, TemplateFieldType::Textarea => null,
            default => throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('Unsupported field type "%s".', $field->type),
            ),
        };
    }

    private function validateNumberValue(TemplateField $field, string $value): void
    {
        if (! is_numeric($value)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be a number.', $field->label),
            );
        }
    }

    private function validateDateValue(TemplateField $field, string $value): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be a valid date.', $field->label),
            );
        }
    }

    private function validateBooleanValue(TemplateField $field, string $value): void
    {
        if (! in_array($value, ['0', '1'], true)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be yes or no.', $field->label),
            );
        }
    }

    private function validateSelectValue(TemplateField $field, string $value): void
    {
        $options = $this->normalizeSelectOptions($field);

        if ($options !== [] && ! in_array($value, $options, true)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be one of the allowed options.', $field->label),
            );
        }
    }

    private function validateMultiselectValue(TemplateField $field, string $value): void
    {
        if ($value === '' || $value === '[]') {
            if ($field->required) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" is required.', $field->label),
                );
            }

            return;
        }

        $selected = $this->decodeMultiselectValue($value);
        $options = $this->normalizeSelectOptions($field);

        foreach ($selected as $item) {
            if ($options !== [] && ! in_array($item, $options, true)) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" contains an invalid option.', $field->label),
                );
            }
        }
    }

    private function validateGridValue(TemplateField $field, string $value): void
    {
        if ($value === '' || $value === '{}') {
            if ($field->required) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" is required.', $field->label),
                );
            }

            return;
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be a valid grid of values.', $field->label),
            );
        }

        $config = $this->normalizeGridConfig($field);
        $rowKeys = array_column($config['rows'], 'key');
        $columnKeys = array_column($config['columns'], 'key');
        $min = $config['input']['min'];
        $max = $config['input']['max'];

        foreach ($decoded as $rowKey => $cells) {
            if (! in_array($rowKey, $rowKeys, true)) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" contains an unknown row.', $field->label),
                );
            }

            if (! is_array($cells)) {
                throw FormEntryAnswerCannotBeSavedException::invalidValue(
                    sprintf('"%s" contains an unknown column.', $field->label),
                );
            }

            foreach ($cells as $columnKey => $cellValue) {
                if (! in_array($columnKey, $columnKeys, true)) {
                    throw FormEntryAnswerCannotBeSavedException::invalidValue(
                        sprintf('"%s" contains an unknown column.', $field->label),
                    );
                }

                if ($cellValue === null || $cellValue === '') {
                    continue;
                }

                if (! is_numeric($cellValue)) {
                    throw FormEntryAnswerCannotBeSavedException::invalidValue(
                        sprintf('"%s" must be numeric.', $field->label),
                    );
                }

                $numericValue = (float) $cellValue;

                if ($numericValue < $min || $numericValue > $max) {
                    throw FormEntryAnswerCannotBeSavedException::invalidValue(
                        sprintf('"%s" must be between %d and %d.', $field->label, $min, $max),
                    );
                }
            }
        }
    }

    private function validateScaleValue(TemplateField $field, string $value): void
    {
        if (! is_numeric($value)) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be a number.', $field->label),
            );
        }

        $numericValue = (float) $value;
        $config = $this->normalizeScaleConfig($field);
        $min = $config['min'];
        $max = $config['max'];
        $step = $config['step'];

        if ($numericValue < $min || $numericValue > $max) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must be between %d and %d.', $field->label, $min, $max),
            );
        }

        $stepsFromMin = ($numericValue - $min) / $step;

        if (abs($stepsFromMin - round($stepsFromMin)) > 0.00001) {
            throw FormEntryAnswerCannotBeSavedException::invalidValue(
                sprintf('"%s" must use step %d.', $field->label, $step),
            );
        }
    }

    /**
     * @return list<string>
     */
    public function decodeMultiselectValue(string $value): array
    {
        if ($value === '' || $value === '[]') {
            return [];
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn ($item): string => (string) $item, $decoded),
            static fn (string $item): bool => $item !== '',
        ));
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function decodeGridValue(string $value): array
    {
        if ($value === '' || $value === '{}') {
            return [];
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return [];
        }

        $result = [];

        foreach ($decoded as $rowKey => $cells) {
            if (! is_array($cells)) {
                continue;
            }

            $result[(string) $rowKey] = array_map(
                static fn ($cellValue): string => (string) $cellValue,
                $cells,
            );
        }

        return $result;
    }

    /**
     * @return array{rows: list<array{key: string, label: string}>, columns: list<array{key: string, label: string}>, input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public function normalizeGridConfig(TemplateField $field): array
    {
        $optionJson = $field->option_json;

        if (! is_array($optionJson)) {
            return [
                'rows' => [],
                'columns' => [],
                'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null],
            ];
        }

        $normalizeEntries = static function (mixed $entries): array {
            if (! is_array($entries)) {
                return [];
            }

            return array_values(array_map(
                static fn ($entry): array => [
                    'key' => (string) ($entry['key'] ?? ''),
                    'label' => (string) ($entry['label'] ?? ''),
                ],
                $entries,
            ));
        };

        $input = is_array($optionJson['input'] ?? null) ? $optionJson['input'] : [];

        return [
            'rows' => $normalizeEntries($optionJson['rows'] ?? []),
            'columns' => $normalizeEntries($optionJson['columns'] ?? []),
            'input' => [
                'type' => (string) ($input['type'] ?? 'number'),
                'min' => (int) ($input['min'] ?? 0),
                'max' => (int) ($input['max'] ?? 100),
                'suffix' => isset($input['suffix']) ? (string) $input['suffix'] : null,
            ],
        ];
    }

    /**
     * @return array{min: int, max: int, step: int}
     */
    public function normalizeScaleConfig(TemplateField $field): array
    {
        $optionJson = $field->option_json;

        if (! is_array($optionJson)) {
            return ['min' => 0, 'max' => 10, 'step' => 1];
        }

        $min = (int) ($optionJson['min'] ?? 0);
        $max = (int) ($optionJson['max'] ?? 10);
        $step = (int) ($optionJson['step'] ?? 1);

        if ($step < 1) {
            $step = 1;
        }

        if ($max < $min) {
            $max = $min;
        }

        return [
            'min' => $min,
            'max' => $max,
            'step' => $step,
        ];
    }

    /**
     * @return list<string>
     */
    public function normalizeSelectOptions(TemplateField $field): array
    {
        $optionJson = $field->option_json;

        if (! is_array($optionJson)) {
            return [];
        }

        if (isset($optionJson['options']) && is_array($optionJson['options'])) {
            return array_values(array_filter(
                array_map(static fn ($option): string => (string) $option, $optionJson['options']),
                static fn (string $option): bool => $option !== '',
            ));
        }

        return array_values(array_filter(
            array_map(static fn ($option): string => (string) $option, $optionJson),
            static fn (string $option): bool => $option !== '',
        ));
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
