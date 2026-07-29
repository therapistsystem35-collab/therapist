<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Templates\Actions\AssignTemplateToCaseAction;
use App\Domains\Templates\Actions\AssignTemplateToSessionAction;
use App\Domains\Templates\Actions\SaveFormEntryAnswerAction;
use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateLevel;
use App\Domains\Templates\Exceptions\FormEntryAnswerCannotBeSavedException;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Filament\Physio\Patients\Support\FormEntryAnswerSaveQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

trait ManagesAssignedTemplates
{
    #[Locked]
    public ?int $fillingEntryId = null;

    /** @var array<int, string|array<int, string>> */
    public array $fillAnswers = [];

    /** @var array<int, string> */
    public array $fillFieldErrors = [];

    public ?int $assignPickerTemplateId = null;

    /** @var list<int> */
    public array $assignPickerTemplateIds = [];

    private ?FormEntryAnswerSaveQueue $fillAnswerSaveQueue = null;

    abstract protected function templateAssignmentLevel(): TemplateLevel;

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
            ->loadMissing(['template', 'answers']);
    }

    public function getAssignPickerTemplatesProperty(): array
    {
        $available = app(ITemplateService::class)->getAvailableTemplates(
            $this->therapistUserId(),
            $this->templateAssignmentLevel()->value,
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

        $therapistUserId = $this->therapistUserId();
        $templateId = (int) $this->assignPickerTemplateId;

        if ($this->templateAssignmentLevel() === TemplateLevel::Case) {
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

        $this->assignPickerTemplateId = null;
        $this->dispatch('close-assign-template-modal');
        $this->notifySuccess('Template assigned.');
    }

    public function openFillTemplateModal(int $entryId): void
    {
        $entry = $this->resolveOwnedFormEntry($entryId);

        if ($entry === null) {
            return;
        }

        $this->fillingEntryId = (int) $entry->id;
        $this->fillAnswers = [];
        $this->fillFieldErrors = [];
        $this->fillAnswerSaveQueue()->reset();

        foreach ($this->answerableFieldsForEntry($entry) as $field) {
            $fieldId = (int) $field->id;
            $answer = $entry->answers->firstWhere('template_field_id', $fieldId);
            $rawValue = $answer?->value ?? '';

            if ($field->type === TemplateFieldType::Multiselect->value) {
                $this->fillAnswers[$fieldId] = app(FormEntryService::class)->decodeMultiselectValue((string) $rawValue);
            } else {
                $this->fillAnswers[$fieldId] = (string) $rawValue;
            }
        }

        $this->dispatch('open-fill-template-modal');
    }

    public function resetFillTemplateModal(): void
    {
        $this->fillingEntryId = null;
        $this->fillAnswers = [];
        $this->fillFieldErrors = [];
        $this->fillAnswerSaveQueue()->reset();
    }

    public function updatedFillAnswers(mixed $value, string $key): void
    {
        if ($this->fillingEntryId === null) {
            return;
        }

        if ($this->isCaseClosed()) {
            return;
        }

        $fieldId = (int) $key;
        $this->persistFillAnswer($fieldId, $this->serializeFillAnswerValue($fieldId, $value));
    }

    public function setFillAnswer(int $fieldId, string $value): void
    {
        if ($this->fillingEntryId === null || $this->isCaseClosed()) {
            return;
        }

        $this->fillAnswers[$fieldId] = $value;
        $this->persistFillAnswer($fieldId, $value);
    }

    /**
     * @param  mixed  $value
     */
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

        return (string) ($value ?? '');
    }

    public function persistFillAnswer(int $fieldId, string $value): void
    {
        if ($this->fillingEntryId === null) {
            return;
        }

        if ($this->isCaseClosed()) {
            return;
        }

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
                } catch (FormEntryAnswerCannotBeSavedException $exception) {
                    $this->fillFieldErrors[$fieldId] = $exception->getMessage();
                }
            },
        );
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

        return Str::limit((string) $firstAnswer->value, 40);
    }

    public function entryStatusLabel(FormEntry $entry): string
    {
        return $entry->filled_at === null ? 'Not yet filled' : 'Last filled '.$entry->filled_at->format('M d, Y g:i A');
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

        if ((int) $entry->therapist_id !== $this->therapistUserId()) {
            return null;
        }

        if ($this->templateAssignmentLevel() === TemplateLevel::Case) {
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
}
