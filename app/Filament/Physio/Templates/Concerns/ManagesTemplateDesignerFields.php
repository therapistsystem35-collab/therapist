<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates\Concerns;

use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;

/**
 * Builder field-row state for {@see \App\Filament\Physio\Templates\EditTemplate}.
 * Structure mutations happen client-side; this concern holds the save-bound array
 * and lock helpers. Persistence stays on the Page → TemplateService.
 */
trait ManagesTemplateDesignerFields
{
    /** @var array<int, array{id: int|null, uid?: string, label: string, type: string, required: bool, options: array<int, string>, scale_min: int, scale_max: int, scale_step: int}> */
    public array $newTemplate_fields = [];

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

    /**
     * @return array{fields: list<array<string, mixed>>, lockedFieldIds: list<int>}
     */
    public function builderFieldsSnapshot(): array
    {
        return [
            'fields' => array_values($this->newTemplate_fields),
            'lockedFieldIds' => $this->lockedFieldIds(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    protected function applyClientFields(array $fields): void
    {
        $this->newTemplate_fields = array_values($fields);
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
