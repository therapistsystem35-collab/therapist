<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates\Concerns;

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use Livewire\Attributes\Locked;

/**
 * In-memory SurveyJS / builder field-row chrome for {@see \App\Filament\Physio\Templates\EditTemplate}.
 * Persistence stays on the Page → Actions / TemplateService.
 */
trait ManagesTemplateDesignerFields
{
    /** @var array<int, array{id: int|null, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}> */
    public array $newTemplate_fields = [];

    #[Locked]
    public ?int $pendingRemoveFieldIndex = null;

    public bool $showRemoveFieldModal = false;

    public function updatedNewTemplateFields(mixed $value, ?string $key = null): void
    {
        if ($key === null || ! str_ends_with($key, '.type')) {
            return;
        }

        $index = (int) explode('.', $key)[0];

        if (($this->newTemplate_fields[$index]['type'] ?? '') === TemplateFieldType::Section->value) {
            $this->newTemplate_fields[$index]['required'] = false;
        }

        if (
            in_array($this->newTemplate_fields[$index]['type'] ?? '', TemplateFieldType::optionBearingValues(), true)
            && ($this->newTemplate_fields[$index]['options'] ?? []) === []
        ) {
            $this->newTemplate_fields[$index]['options'] = [''];
        }
    }

    public function addField(): void
    {
        $this->newTemplate_fields[] = app(TemplateService::class)->emptyBuilderFieldRow();
    }

    public function addFieldAfter(int $afterIndex): void
    {
        if (! isset($this->newTemplate_fields[$afterIndex])) {
            return;
        }

        array_splice(
            $this->newTemplate_fields,
            $afterIndex + 1,
            0,
            [app(TemplateService::class)->emptyBuilderFieldRow()],
        );
        $this->newTemplate_fields = array_values($this->newTemplate_fields);
    }

    public function removeField(int $index): void
    {
        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        unset($this->newTemplate_fields[$index]);
        $this->newTemplate_fields = array_values($this->newTemplate_fields);
    }

    public function confirmRemoveField(int $index): void
    {
        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        $this->pendingRemoveFieldIndex = $index;
        $this->showRemoveFieldModal = true;
    }

    public function closeRemoveFieldModal(): void
    {
        $this->pendingRemoveFieldIndex = null;
        $this->showRemoveFieldModal = false;
    }

    public function performRemoveField(): void
    {
        if ($this->pendingRemoveFieldIndex === null) {
            return;
        }

        $this->removeField($this->pendingRemoveFieldIndex);
        $this->closeRemoveFieldModal();
    }

    public function pendingRemoveFieldLabel(): string
    {
        if ($this->pendingRemoveFieldIndex === null) {
            return 'this question';
        }

        $label = trim((string) ($this->newTemplate_fields[$this->pendingRemoveFieldIndex]['label'] ?? ''));

        return $label !== '' ? $label : 'Untitled question';
    }

    public function pendingRemoveFieldIsLocked(): bool
    {
        if ($this->pendingRemoveFieldIndex === null) {
            return false;
        }

        return $this->fieldContentIsLocked($this->newTemplate_fields[$this->pendingRemoveFieldIndex] ?? []);
    }

    public function reorderField(int $fromIndex, int $toIndex): void
    {
        if ($fromIndex === $toIndex) {
            return;
        }

        if (! isset($this->newTemplate_fields[$fromIndex]) || ! isset($this->newTemplate_fields[$toIndex])) {
            return;
        }

        $fields = $this->newTemplate_fields;
        $moved = array_splice($fields, $fromIndex, 1);
        array_splice($fields, $toIndex, 0, $moved);

        $this->newTemplate_fields = $fields;
    }

    public function addFieldOption(int $fieldIndex): void
    {
        if (! isset($this->newTemplate_fields[$fieldIndex])) {
            return;
        }

        $this->newTemplate_fields[$fieldIndex]['options'][] = '';
    }

    public function removeFieldOption(int $fieldIndex, int $optionIndex): void
    {
        if (! isset($this->newTemplate_fields[$fieldIndex]['options'][$optionIndex])) {
            return;
        }

        unset($this->newTemplate_fields[$fieldIndex]['options'][$optionIndex]);
        $this->newTemplate_fields[$fieldIndex]['options'] = array_values(
            $this->newTemplate_fields[$fieldIndex]['options'],
        );
    }

    public function summaryTotalQuestions(): int
    {
        return count($this->newTemplate_fields);
    }

    public function summaryRequiredQuestions(): int
    {
        return count(array_filter(
            $this->newTemplate_fields,
            static fn (array $field): bool => (bool) ($field['required'] ?? false),
        ));
    }

    public function fieldsAreLocked(): bool
    {
        if (! $this->isEditing()) {
            return false;
        }

        $template = $this->currentTemplate();

        if ($template === null) {
            return false;
        }

        return ! app(TemplateService::class)->canMutateCustomTemplateFields($template, (int) auth()->id());
    }

    public function lockedFieldsMessage(): string
    {
        $count = $this->lockedFieldsUsageCount();

        $reference = match (true) {
            $count === 1 => '1 existing patient entry references some of these questions',
            $count > 1 => "{$count} existing patient entries reference some of these questions",
            default => 'Existing filled patient entries reference some of these questions',
        };

        return "{$reference}, so their wording and type are locked to protect that data. "
            .'You can still add new questions, reorder any question, and delete one — '
            .'deleting a question that already has answers archives it instead of removing it, so its answer history is kept.';
    }

    public function fieldContentIsLocked(array $field): bool
    {
        $fieldId = $field['id'] ?? null;

        if ($fieldId === null) {
            return false;
        }

        return in_array((int) $fieldId, $this->lockedFieldIds(), true);
    }

    abstract public function isEditing(): bool;

    abstract protected function currentTemplate(): ?Template;

    abstract protected function lockedFieldsUsageCount(): int;

    /**
     * @return list<int>
     */
    abstract protected function lockedFieldIds(): array;
}
