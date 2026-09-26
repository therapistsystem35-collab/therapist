<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates\Concerns;

use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use Livewire\Attributes\Locked;

/**
 * In-memory builder field-row chrome for {@see \App\Filament\Physio\Templates\EditTemplate}.
 * Persistence stays on the Page → Actions / TemplateService.
 */
trait ManagesTemplateDesignerFields
{
    /** @var array<int, array{id: int|null, uid?: string, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}> */
    public array $newTemplate_fields = [];

    #[Locked]
    public ?int $pendingRemoveFieldIndex = null;

    public bool $showRemoveFieldModal = false;

    public function updatedNewTemplateFields(mixed $value, ?string $key = null): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

        if ($key === null || ! str_ends_with($key, '.type')) {
            return;
        }

        $index = (int) explode('.', $key)[0];

        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        if ($this->fieldContentIsLocked($this->newTemplate_fields[$index])) {
            return;
        }

        $this->reconcileFieldTypeConfig($index);
    }

    public function addField(): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

        $this->newTemplate_fields[] = app(TemplateService::class)->emptyBuilderFieldRow();
    }

    public function addFieldOfType(string $type): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

        $fieldType = TemplateFieldType::tryFrom($type);

        if ($fieldType === null || $fieldType === TemplateFieldType::Grid) {
            return;
        }

        $row = app(TemplateService::class)->emptyBuilderFieldRow();
        $row['type'] = $fieldType->value;
        $this->newTemplate_fields[] = $row;
        $this->reconcileFieldTypeConfig(count($this->newTemplate_fields) - 1);
    }

    public function addFieldAfter(int $afterIndex): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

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

    public function duplicateField(int $index): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        $clone = $this->newTemplate_fields[$index];
        $clone['id'] = null;
        $clone['uid'] = bin2hex(random_bytes(8));
        $label = trim((string) ($clone['label'] ?? ''));
        $clone['label'] = $label !== '' ? $label.' (copy)' : '';

        array_splice($this->newTemplate_fields, $index + 1, 0, [$clone]);
        $this->newTemplate_fields = array_values($this->newTemplate_fields);
    }

    public function removeField(int $index): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        unset($this->newTemplate_fields[$index]);
        $this->newTemplate_fields = array_values($this->newTemplate_fields);
    }

    public function confirmRemoveField(int $index): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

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
        if ($this->questionsAreReadOnly()) {
            return;
        }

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

    /**
     * @param  list<string>  $keys
     */
    public function reorderFieldsByKeys(array $keys): void
    {
        if ($this->questionsAreReadOnly() || $keys === []) {
            return;
        }

        $keyed = [];

        foreach ($this->newTemplate_fields as $index => $field) {
            $keyed[$this->fieldWireKey($index)] = $field;
        }

        $reordered = [];

        foreach ($keys as $key) {
            if (! is_string($key) || $key === '' || ! isset($keyed[$key])) {
                continue;
            }

            $reordered[] = $keyed[$key];
            unset($keyed[$key]);
        }

        foreach ($keyed as $remaining) {
            $reordered[] = $remaining;
        }

        if ($reordered === []) {
            return;
        }

        $this->newTemplate_fields = array_values($reordered);
    }

    public function addFieldOption(int $fieldIndex): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

        if (! isset($this->newTemplate_fields[$fieldIndex])) {
            return;
        }

        $this->newTemplate_fields[$fieldIndex]['options'][] = '';
    }

    public function removeFieldOption(int $fieldIndex, int $optionIndex): void
    {
        if ($this->questionsAreReadOnly()) {
            return;
        }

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
        if ($this->questionsAreReadOnly()) {
            return true;
        }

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
        if ($this->questionsAreReadOnly()) {
            return 'This is a system template. You can preview questions and review responses, but you cannot change the form.';
        }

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

    public function fieldWireKey(int $index): string
    {
        $field = $this->newTemplate_fields[$index] ?? [];

        if (! empty($field['id'])) {
            return 'field-id-'.(int) $field['id'];
        }

        if (empty($field['uid']) || ! is_string($field['uid'])) {
            $this->newTemplate_fields[$index]['uid'] = bin2hex(random_bytes(8));
            $field = $this->newTemplate_fields[$index];
        }

        return 'field-uid-'.$field['uid'];
    }

    protected function reconcileFieldTypeConfig(int $index): void
    {
        if (! isset($this->newTemplate_fields[$index])) {
            return;
        }

        $typeValue = (string) ($this->newTemplate_fields[$index]['type'] ?? '');
        $type = TemplateFieldType::tryFrom($typeValue);

        if ($type === null) {
            return;
        }

        if ($type === TemplateFieldType::Section) {
            $this->newTemplate_fields[$index]['required'] = false;
            $this->newTemplate_fields[$index]['options'] = [];

            return;
        }

        if ($type->bearsOptions()) {
            $options = $this->newTemplate_fields[$index]['options'] ?? [];
            if (! is_array($options) || $options === []) {
                $this->newTemplate_fields[$index]['options'] = [''];
            }

            return;
        }

        if ($type->bearsScaleConfig()) {
            $this->newTemplate_fields[$index]['options'] = [];
            $this->newTemplate_fields[$index]['scale_min'] = (int) ($this->newTemplate_fields[$index]['scale_min'] ?? 0);
            $this->newTemplate_fields[$index]['scale_max'] = (int) ($this->newTemplate_fields[$index]['scale_max'] ?? 10);
            $this->newTemplate_fields[$index]['scale_step'] = max(1, (int) ($this->newTemplate_fields[$index]['scale_step'] ?? 1));

            return;
        }

        $this->newTemplate_fields[$index]['options'] = [];
    }

    protected function questionsAreReadOnly(): bool
    {
        return property_exists($this, 'questionsReadOnly') && (bool) $this->questionsReadOnly;
    }

    abstract public function isEditing(): bool;

    abstract protected function currentTemplate(): ?Template;

    abstract protected function lockedFieldsUsageCount(): int;

    /**
     * @return list<int>
     */
    abstract protected function lockedFieldIds(): array;
}
