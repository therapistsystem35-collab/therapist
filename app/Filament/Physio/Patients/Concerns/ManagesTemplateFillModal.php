<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Domains\Templates\Support\TemplateFillLayoutResolver;
use App\Filament\Physio\Patients\Support\FormEntryAnswerSaveQueue;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

/**
 * Fill / preview modal for an assigned template entry.
 * Assignment list orchestration lives in {@see ManagesAssignedTemplates}.
 */
trait ManagesTemplateFillModal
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

    private ?FormEntryAnswerSaveQueue $fillAnswerSaveQueue = null;

    abstract protected function resolveOwnedFormEntry(int $entryId): ?FormEntry;

    protected function initializeAssignedTemplateSupport(): void
    {
        $this->fillAnswerSaveQueue = new FormEntryAnswerSaveQueue;
    }

    private function fillAnswerSaveQueue(): FormEntryAnswerSaveQueue
    {
        return $this->fillAnswerSaveQueue ??= new FormEntryAnswerSaveQueue;
    }

    public function getFillingEntryProperty(): ?FormEntry
    {
        if ($this->fillingEntryId === null) {
            return null;
        }

        return $this->resolveOwnedFormEntry($this->fillingEntryId);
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
        $this->fillAnswers = app(FormEntryService::class)->decodedFillAnswers($entry);
        $this->fillFieldErrors = [];
        $this->fillSaveInFlight = 0;
        $this->fillSavedIndicator = $entry->filled_at !== null;
        $this->fillIsDirty = false;
        $this->fillAnswerSaveQueue()->reset();

        $this->dispatch(
            'open-fill-template-modal',
            context: $this->fillTemplateModalContext(),
        );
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
        $this->dispatch(
            'close-fill-template-modal',
            context: $this->fillTemplateModalContext(),
        );
    }

    /**
     * Alpine open/close listeners filter on this so case Page and session
     * island do not both react to the shared fillTemplateModal store.
     */
    protected function fillTemplateModalContext(): string
    {
        if (method_exists($this, 'templateAssignmentContext')) {
            return (string) $this->templateAssignmentContext();
        }

        return 'case';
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

    /**
     * @return array{ok: bool, unchanged?: bool}
     */
    public function saveFillTemplateAnswers(): array
    {
        if ($this->fillingEntryId === null || $this->isCaseClosed() || $this->fillModalMode !== 'fill') {
            return ['ok' => false];
        }

        if (! $this->fillIsDirty) {
            $this->skipRender();

            return ['ok' => true, 'unchanged' => true];
        }

        $entry = $this->fillingEntry;

        if ($entry === null) {
            return ['ok' => false];
        }

        if ($entry->injury_id !== null) {
            $injury = Injury::query()->findOrFail((int) $entry->injury_id);
            $this->authorize('update', $injury);
        } elseif ($entry->session_id !== null) {
            $session = WorkoutSession::query()->findOrFail((int) $entry->session_id);
            $this->authorize('update', $session);
        }

        $formEntryService = app(FormEntryService::class);
        $hadError = false;
        $answeredFieldIds = array_fill_keys(
            FormAnswer::query()
                ->where('form_entry_id', (int) $entry->id)
                ->pluck('template_field_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all(),
            true,
        );

        foreach ($formEntryService->answerableFields($entry) as $field) {
            if ($formEntryService->fieldIsReadOnlyOnEntry($entry, $field)) {
                continue;
            }

            if (isset($answeredFieldIds[(int) $field->id])) {
                continue;
            }

            $fieldId = (int) $field->id;
            $serialized = $formEntryService->serializeFillAnswerValue(
                $entry,
                $fieldId,
                $this->fillAnswers[$fieldId] ?? '',
            );
            $this->persistFillAnswer($fieldId, $serialized);

            if (isset($this->fillFieldErrors[$fieldId])) {
                $hadError = true;
            }
        }

        if ($hadError) {
            return ['ok' => false];
        }

        $this->fillIsDirty = false;
        $this->fillSavedIndicator = true;

        return ['ok' => true];
    }

    public function deleteFillAnswer(int $fieldId): void
    {
        if ($this->fillingEntryId === null || $this->isCaseClosed() || $this->fillModalMode !== 'fill') {
            return;
        }

        $entry = $this->fillingEntry;

        if ($entry === null) {
            return;
        }

        $this->authorizeFillEntry($entry);

        try {
            app(FormEntryService::class)->deleteAnswer(
                (int) $entry->id,
                $fieldId,
                $this->therapistUserId(),
            );
        } catch (FormEntryAnswerCannotBeSavedException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $field = $entry->template?->fields->firstWhere('id', $fieldId);
        $type = TemplateFieldType::tryFrom((string) ($field?->type ?? ''));
        $this->fillAnswers[$fieldId] = $type === TemplateFieldType::Multiselect || $type === TemplateFieldType::Grid
            ? []
            : '';
        unset($this->fillFieldErrors[$fieldId], $this->fillingEntry);
        $this->notifySuccess('Answer deleted.');
    }

    public function deleteFillResponse(): void
    {
        if ($this->fillingEntryId === null || $this->isCaseClosed() || $this->fillModalMode !== 'fill') {
            return;
        }

        $entry = $this->fillingEntry;

        if ($entry === null) {
            return;
        }

        $this->authorizeFillEntry($entry);

        try {
            app(FormEntryService::class)->deleteResponse(
                (int) $entry->id,
                $this->therapistUserId(),
            );
        } catch (FormEntryAnswerCannotBeSavedException $exception) {
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->resetFillTemplateModal();
        unset($this->assignedTemplates, $this->assignedTemplatesForAssessment);
        $this->notifySuccess('Response deleted.');
    }

    private function authorizeFillEntry(FormEntry $entry): void
    {
        if ($entry->injury_id !== null) {
            $injury = Injury::query()->findOrFail((int) $entry->injury_id);
            $this->authorize('update', $injury);

            return;
        }

        if ($entry->session_id !== null) {
            $session = WorkoutSession::query()->findOrFail((int) $entry->session_id);
            $this->authorize('update', $session);
        }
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

        $formEntryService = app(FormEntryService::class);

        return (new SurveyJsTemplateMapper)->fromDraftFields(
            $formEntryService->draftFieldArrays($entry),
            $formEntryService->entryDisplayName($entry),
        );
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

        return (new SurveyJsTemplateMapper)->surveyDataFromFillAnswers(
            app(FormEntryService::class)->draftFieldArrays($entry),
            $this->fillAnswers,
        );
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
                        app(FormEntryService::class)->saveAnswer(new SaveFormEntryAnswerData(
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
        return app(FormEntryService::class)->fieldByKey($entry, $fieldKey);
    }

    public function fieldAnswerValue(FormEntry $entry, TemplateField $field): string|array
    {
        return app(FormEntryService::class)->decodedAnswerValue($entry, $field);
    }

    public function fillFieldIsReadOnly(FormEntry $entry, TemplateField $field): bool
    {
        return app(FormEntryService::class)->fieldIsReadOnlyOnEntry($entry, $field);
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function displayFieldsForEntry(FormEntry $entry): Collection
    {
        return app(FormEntryService::class)->visibleFields($entry);
    }
}
