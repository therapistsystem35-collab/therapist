<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Actions\AssignTemplateToCaseAction;
use App\Domains\Templates\Actions\AssignTemplateToSessionAction;
use App\Domains\Templates\Actions\SaveFormEntryAnswerAction;
use App\Domains\Templates\Actions\UnassignTemplateAssignmentAction;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Exceptions\TemplateCannotBeAssignedException;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Domains\Templates\Support\TemplateFillLayoutResolver;
use App\Filament\Physio\Patients\Support\FormEntryAnswerSaveQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Throwable;

trait ManagesAssignedTemplates
{
    #[Locked]
    public ?int $fillingEntryId = null;

    public string $fillModalMode = 'fill';

    /** @var array<int, string|array<int, string>> */
    public array $fillAnswers = [];

    /** @var array<int, string> */
    public array $fillFieldErrors = [];

    public int $fillSaveInFlight = 0;

    public bool $fillSavedIndicator = false;

    public bool $fillIsDirty = false;

    public ?int $assignPickerTemplateId = null;

    /** @var list<int> */
    public array $assignPickerTemplateIds = [];

    #[Locked]
    public ?int $removeAssignedTemplateEntryId = null;

    public ?string $removeAssignedTemplateName = null;

    private ?FormEntryAnswerSaveQueue $fillAnswerSaveQueue = null;

    abstract protected function templateAssignmentContext(): string;

    abstract protected function templateAssignmentTargetId(): int;

    abstract protected function assignedTemplatesList(): Collection;

    protected function initializeAssignedTemplateSupport(): void
    {
        $this->fillAnswerSaveQueue = new FormEntryAnswerSaveQueue;
    }

    private function fillAnswerSaveQueue(): FormEntryAnswerSaveQueue
    {
        return $this->fillAnswerSaveQueue ??= new FormEntryAnswerSaveQueue;
    }

    public function getAssignedTemplatesProperty(): Collection
    {
        return $this->assignedTemplatesList()
            ->loadMissing(['template', 'answers.templateField']);
    }

    public function getAssignPickerTemplatesProperty(): array
    {
        $available = app(ITemplateService::class)->getAvailableTemplates(
            $this->therapistUserId(),
            $this->templateAssignmentContext(),
        );

        return array_merge(
            $available['system']->all(),
            $available['custom']->all(),
        );
    }

    public function getFillingEntryProperty(): ?FormEntry
    {
        if ($this->fillingEntryId === null) {
            return null;
        }

        return $this->resolveOwnedFormEntry($this->fillingEntryId);
    }

    public function openAssignTemplateModal(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            $this->dispatch('close-assign-template-modal');

            return;
        }

        $this->assignPickerTemplateId = null;
        $this->assignPickerTemplateIds = collect($this->assignPickerTemplates)
            ->map(static fn ($template): int => (int) $template->id)
            ->values()
            ->all();

        $this->dispatch('open-assign-template-modal');
    }

    public function resetAssignTemplateModal(): void
    {
        $this->assignPickerTemplateId = null;
    }

    public function assignSelectedTemplate(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->assignPickerTemplateId === null) {
            return;
        }

        if ($this->templateAssignmentContext() === 'case') {
            $injury = Injury::query()->findOrFail($this->templateAssignmentTargetId());
            $this->authorize('update', $injury);
        } else {
            $session = WorkoutSession::query()->findOrFail($this->templateAssignmentTargetId());
            $this->authorize('update', $session);
        }

        $therapistUserId = $this->therapistUserId();
        $templateId = (int) $this->assignPickerTemplateId;

        try {
            if ($this->templateAssignmentContext() === 'case') {
                app(AssignTemplateToCaseAction::class)->execute(new AssignTemplateToCaseData(
                    templateId: $templateId,
                    injuryId: $this->templateAssignmentTargetId(),
                    therapistUserId: $therapistUserId,
                ));
            } else {
                app(AssignTemplateToSessionAction::class)->execute(new AssignTemplateToSessionData(
                    templateId: $templateId,
                    sessionId: $this->templateAssignmentTargetId(),
                    therapistUserId: $therapistUserId,
                ));
            }
        } catch (TemplateCannotBeAssignedException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            $message = trim($throwable->getMessage());
            $this->notifyError($message !== '' ? $message : 'Template could not be assigned.');

            return;
        }

        $this->assignPickerTemplateId = null;
        unset($this->assignedTemplates, $this->assignedTemplatesForAssessment);
        $this->dispatch('close-assign-template-modal');
        $this->dispatch('assign-template-succeeded', context: $this->templateAssignmentContext());
        $this->notifySuccess('Template assigned.');
    }

    public function openFillTemplateModal(int $entryId): void
    {
        $this->openViewTemplateModal($entryId);
    }

    public function openViewTemplateModal(int $entryId): void
    {
        $this->openTemplateEntryModal(
            $entryId,
            $this->isCaseClosed() ? 'preview' : 'fill',
        );
    }

    public function switchFillTemplateModalToEdit(): void
    {
        if ($this->fillingEntryId === null || $this->isCaseClosed()) {
            return;
        }

        $this->fillModalMode = 'fill';
        $this->fillIsDirty = false;
        $this->dispatch(
            'template-survey-fill-sync',
            readOnly: false,
            wireId: $this->getId(),
        );
    }

    private function openTemplateEntryModal(int $entryId, string $mode): void
    {
        $entry = $this->resolveOwnedFormEntry($entryId);

        if ($entry === null) {
            return;
        }

        $this->fillingEntryId = (int) $entry->id;
        $this->fillModalMode = $mode === 'preview' ? 'preview' : 'fill';
        $this->fillAnswers = [];
        $this->fillFieldErrors = [];
        $this->fillSaveInFlight = 0;
        $this->fillSavedIndicator = $entry->filled_at !== null;
        $this->fillIsDirty = false;
        $this->fillAnswerSaveQueue()->reset();

        foreach ($this->answerableFieldsForEntry($entry) as $field) {
            $fieldId = (int) $field->id;
            $answer = $entry->answers->firstWhere('template_field_id', $fieldId);
            $rawValue = $answer?->value ?? '';

            if ($field->type === TemplateFieldType::Multiselect->value) {
                $this->fillAnswers[$fieldId] = app(FormEntryService::class)->decodeMultiselectValue((string) $rawValue);
            } elseif ($field->type === TemplateFieldType::Grid->value) {
                $this->fillAnswers[$fieldId] = app(FormEntryService::class)->decodeGridValue((string) $rawValue);
            } else {
                $this->fillAnswers[$fieldId] = (string) $rawValue;
            }
        }

        $this->dispatch('open-fill-template-modal');
    }

    public function resetFillTemplateModal(): void
    {
        $this->fillingEntryId = null;
        $this->fillModalMode = 'fill';
        $this->fillAnswers = [];
        $this->fillFieldErrors = [];
        $this->fillSaveInFlight = 0;
        $this->fillSavedIndicator = false;
        $this->fillIsDirty = false;
        $this->fillAnswerSaveQueue()->reset();
        $this->dispatch('close-fill-template-modal');
    }

    public function confirmRemoveAssignedTemplate(int $entryId): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        $entry = $this->resolveOwnedFormEntry($entryId);

        if ($entry === null) {
            return;
        }

        $this->removeAssignedTemplateEntryId = (int) $entry->id;
        $this->removeAssignedTemplateName = $this->entryDisplayName($entry);
        $this->dispatch(
            'open-remove-assigned-template-modal',
            context: $this->templateAssignmentContext(),
        );
    }

    public function resetRemoveAssignedTemplateModal(): void
    {
        $this->removeAssignedTemplateEntryId = null;
        $this->removeAssignedTemplateName = null;
    }

    public function removeAssignedTemplate(): void
    {
        if (! $this->assertCaseOpenForMutation()) {
            return;
        }

        if ($this->removeAssignedTemplateEntryId === null) {
            return;
        }

        if ($this->templateAssignmentContext() === 'case') {
            $injury = Injury::query()->findOrFail($this->templateAssignmentTargetId());
            $this->authorize('update', $injury);
        } else {
            $session = WorkoutSession::query()->findOrFail($this->templateAssignmentTargetId());
            $this->authorize('update', $session);
        }

        app(UnassignTemplateAssignmentAction::class)->execute(
            $this->removeAssignedTemplateEntryId,
            $this->therapistUserId(),
        );

        if ($this->fillingEntryId === $this->removeAssignedTemplateEntryId) {
            $this->resetFillTemplateModal();
        }

        $this->resetRemoveAssignedTemplateModal();
        $this->dispatch(
            'close-remove-assigned-template-modal',
            context: $this->templateAssignmentContext(),
        );
        $this->notifySuccess('Template unassigned.');
    }

    public function fillSaveStatusKey(): string
    {
        if ($this->fillFieldErrors !== []) {
            return 'error';
        }

        if ($this->fillSaveInFlight > 0) {
            return 'saving';
        }

        if ($this->fillIsDirty) {
            return 'dirty';
        }

        if ($this->fillSavedIndicator) {
            return 'saved';
        }

        return 'idle';
    }

    public function fillSaveStatusLabel(): string
    {
        if ($this->fillModalMode === 'preview' || $this->isCaseClosed()) {
            return 'Read-only view';
        }

        return match ($this->fillSaveStatusKey()) {
            'error' => 'Some fields need attention',
            'saving' => 'Saving…',
            'dirty' => 'Unsaved changes',
            'saved' => 'Saved',
            default => '',
        };
    }

    public function updatedFillAnswers(mixed $value, string $key): void
    {
        if ($this->fillingEntryId === null) {
            return;
        }

        if ($this->isCaseClosed() || $this->fillModalMode !== 'fill') {
            return;
        }

        $this->fillIsDirty = true;
        $this->fillSavedIndicator = false;
    }

    public function setFillAnswer(int $fieldId, string $value): void
    {
        if ($this->fillingEntryId === null || $this->isCaseClosed() || $this->fillModalMode !== 'fill') {
            return;
        }

        $this->fillAnswers[$fieldId] = $value;
        $this->fillIsDirty = true;
        $this->fillSavedIndicator = false;
    }

    /**
     * Stage a SurveyJS question value in memory until the therapist clicks Save.
     */
    public function saveSurveyFillAnswer(string $questionName, mixed $rawValue): void
    {
        if ($this->fillingEntryId === null || $this->isCaseClosed() || $this->fillModalMode !== 'fill') {
            return;
        }

        if (! preg_match('/^field_(\d+)$/', $questionName, $matches)) {
            return;
        }

        $fieldId = (int) $matches[1];
        $entry = $this->fillingEntry;
        $field = $entry?->template?->fields->firstWhere('id', $fieldId);
        $type = TemplateFieldType::tryFrom((string) ($field?->type ?? ''));

        if ($field === null || $type === null || ! $type->isAnswerable()) {
            return;
        }

        $mapper = new SurveyJsTemplateMapper;
        $stored = $mapper->serializeValue($type, $rawValue);

        if ($type === TemplateFieldType::Multiselect) {
            $this->fillAnswers[$fieldId] = is_array($rawValue) ? array_values($rawValue) : [];
        } elseif ($type === TemplateFieldType::Grid) {
            $this->fillAnswers[$fieldId] = is_array($rawValue) ? $rawValue : [];
        } else {
            $this->fillAnswers[$fieldId] = $stored;
        }

        unset($this->fillFieldErrors[$fieldId]);
        $this->fillIsDirty = true;
        $this->fillSavedIndicator = false;
    }

    public function saveFillTemplateAnswers(): void
    {
        if ($this->fillingEntryId === null || $this->isCaseClosed() || $this->fillModalMode !== 'fill') {
            return;
        }

        if (! $this->fillIsDirty) {
            return;
        }

        $entry = $this->fillingEntry;

        if ($entry === null) {
            return;
        }

        if ($entry->injury_id !== null) {
            $injury = Injury::query()->findOrFail((int) $entry->injury_id);
            $this->authorize('update', $injury);
        } elseif ($entry->session_id !== null) {
            $session = WorkoutSession::query()->findOrFail((int) $entry->session_id);
            $this->authorize('update', $session);
        }

        $hadError = false;

        foreach ($this->answerableFieldsForEntry($entry) as $field) {
            $fieldId = (int) $field->id;
            $serialized = $this->serializeFillAnswerValue($fieldId, $this->fillAnswers[$fieldId] ?? '');
            $this->persistFillAnswer($fieldId, $serialized);

            if (isset($this->fillFieldErrors[$fieldId])) {
                $hadError = true;
            }
        }

        if ($hadError) {
            return;
        }

        $this->fillIsDirty = false;
        $this->fillSavedIndicator = true;
        $this->notifySuccess('Answers saved.');
    }

    /**
     * @return array<string, mixed>
     */
    public function fillSurveySchema(): array
    {
        $entry = $this->fillingEntry;

        if ($entry === null) {
            return ['pages' => [['name' => 'page1', 'elements' => []]]];
        }

        $fields = $this->displayFieldsForEntry($entry)
            ->map(static fn (TemplateField $field): array => [
                'id' => (int) $field->id,
                'label' => (string) $field->label,
                'type' => (string) $field->type,
                'required' => (bool) $field->required,
                'option_json' => is_array($field->option_json) ? $field->option_json : null,
            ])
            ->values()
            ->all();

        return (new SurveyJsTemplateMapper)->fromDraftFields($fields, $this->entryDisplayName($entry));
    }

    /**
     * @return array<string, mixed>
     */
    public function fillSurveyData(): array
    {
        $entry = $this->fillingEntry;

        if ($entry === null) {
            return [];
        }

        $fields = $this->displayFieldsForEntry($entry)
            ->map(static fn (TemplateField $field): array => [
                'id' => (int) $field->id,
                'label' => (string) $field->label,
                'type' => (string) $field->type,
                'required' => (bool) $field->required,
                'option_json' => is_array($field->option_json) ? $field->option_json : null,
            ])
            ->values()
            ->all();

        return (new SurveyJsTemplateMapper)->surveyDataFromFillAnswers($fields, $this->fillAnswers);
    }

    private function serializeFillAnswerValue(int $fieldId, mixed $value): string
    {
        $entry = $this->fillingEntry;

        if ($entry === null) {
            return is_array($value) ? json_encode(array_values($value), JSON_THROW_ON_ERROR) : (string) ($value ?? '');
        }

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

    public function persistFillAnswer(int $fieldId, string $value): void
    {
        if ($this->fillingEntryId === null) {
            return;
        }

        if ($this->isCaseClosed() || $this->fillModalMode !== 'fill') {
            return;
        }

        $this->fillSaveInFlight++;

        try {
            $this->fillAnswerSaveQueue()->persist(
                $fieldId,
                $value,
                function (string $valueToSave) use ($fieldId): void {
                    try {
                        app(SaveFormEntryAnswerAction::class)->execute(new SaveFormEntryAnswerData(
                            formEntryId: (int) $this->fillingEntryId,
                            templateFieldId: $fieldId,
                            value: $valueToSave,
                            therapistUserId: $this->therapistUserId(),
                        ));

                        unset($this->fillFieldErrors[$fieldId]);
                        $this->fillSavedIndicator = true;
                    } catch (FormEntryAnswerCannotBeSavedException $exception) {
                        $this->fillFieldErrors[$fieldId] = $exception->getMessage();
                        $this->dispatch('template-survey-fill-errors', errors: [
                            'field_'.$fieldId => $exception->getMessage(),
                        ]);
                    }
                },
            );
        } finally {
            $this->fillSaveInFlight = max(0, $this->fillSaveInFlight - 1);
        }
    }

    /**
     * @return list<string>
     */
    public function selectOptionsForField(TemplateField $field): array
    {
        return app(FormEntryService::class)->normalizeSelectOptions($field);
    }

    /**
     * @return array{min: int, max: int, step: int}
     */
    public function scaleConfigForField(TemplateField $field): array
    {
        return app(FormEntryService::class)->normalizeScaleConfig($field);
    }

    /**
     * @return array{rows: list<array{key: string, label: string}>, columns: list<array{key: string, label: string}>, input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public function gridConfigForField(TemplateField $field): array
    {
        return app(FormEntryService::class)->normalizeGridConfig($field);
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
        $value = $this->formatEntryAnswerPreview($entry, (int) $firstAnswer->template_field_id, (string) $firstAnswer->value);

        if ($label === '') {
            return $value;
        }

        return Str::limit($label.': '.$value, 60);
    }

    public function entryStatusLabel(FormEntry $entry): string
    {
        return $entry->filled_at === null ? 'Not yet filled' : 'Last filled '.$entry->filled_at->format('M d, Y g:i A');
    }

    public function entryDisplayName(FormEntry $entry): string
    {
        $name = trim((string) ($entry->template?->name ?? ''));

        return $name !== '' ? $name : 'Deleted template';
    }

    public function isFillModalPreview(): bool
    {
        return $this->fillModalMode === 'preview';
    }

    public function fillLayoutView(): ?string
    {
        $entry = $this->fillingEntry;

        if ($entry === null) {
            return null;
        }

        return app(TemplateFillLayoutResolver::class)->resolve($entry->template);
    }

    public function fieldForEntryByKey(FormEntry $entry, string $fieldKey): ?TemplateField
    {
        return $this->activeFieldsForEntry($entry)
            ->first(static fn (TemplateField $field): bool => (string) $field->field_key === $fieldKey);
    }

    public function fieldAnswerValue(FormEntry $entry, TemplateField $field): string|array
    {
        $answer = $entry->answers->firstWhere('template_field_id', (int) $field->id);
        $rawValue = (string) ($answer?->value ?? '');

        if ($field->type === TemplateFieldType::Multiselect->value) {
            return app(FormEntryService::class)->decodeMultiselectValue($rawValue);
        }

        if ($field->type === TemplateFieldType::Grid->value) {
            return app(FormEntryService::class)->decodeGridValue($rawValue);
        }

        return $rawValue;
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function displayFieldsForEntry(FormEntry $entry): Collection
    {
        return $this->activeFieldsForEntry($entry);
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function answerableFieldsForEntry(FormEntry $entry): Collection
    {
        return $this->activeFieldsForEntry($entry)
            ->filter(static function (TemplateField $field): bool {
                $type = TemplateFieldType::tryFrom($field->type);

                return $type !== null && $type->isAnswerable();
            })
            ->values();
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function activeFieldsForEntry(FormEntry $entry): Collection
    {
        return $entry->template?->fields
            ->filter(static fn (TemplateField $field): bool => $field->archived_at === null)
            ->sortBy('order_indx')
            ->values() ?? new Collection;
    }

    protected function resolveOwnedFormEntry(int $entryId): ?FormEntry
    {
        $entry = app(IFormEntryService::class)->findWithAnswers($entryId);

        if ($entry === null) {
            return null;
        }

        if (! $entry->isActive()) {
            return null;
        }

        if ((int) $entry->therapist_id !== $this->therapistUserId()) {
            return null;
        }

        if ($this->templateAssignmentContext() === 'case') {
            if ((int) $entry->injury_id !== $this->templateAssignmentTargetId() || $entry->session_id !== null) {
                return null;
            }
        } else {
            if ((int) $entry->session_id !== $this->templateAssignmentTargetId() || $entry->injury_id !== null) {
                return null;
            }
        }

        return $entry;
    }

    private function formatEntryAnswerPreview(FormEntry $entry, int $fieldId, string $rawValue): string
    {
        $field = $entry->template?->fields->firstWhere('id', $fieldId);

        if ($field === null || $rawValue === '') {
            return $rawValue;
        }

        $fieldType = TemplateFieldType::tryFrom((string) $field->type);

        return match ($fieldType) {
            TemplateFieldType::Boolean => $rawValue === '1' ? 'Yes' : ($rawValue === '0' ? 'No' : $rawValue),
            TemplateFieldType::Multiselect => implode(', ', app(FormEntryService::class)->decodeMultiselectValue($rawValue)),
            default => $rawValue,
        };
    }
}
