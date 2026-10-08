<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates\Concerns;

use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\TemplateField;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Google Forms–style Responses tab chrome for {@see \App\Filament\Physio\Templates\EditTemplate}.
 *
 * Expects the host page to provide {@see FormEntryService} as `$this->formEntryService`
 * and {@see notifyError()}.
 */
trait ManagesTemplateResponses
{
    public string $builderTab = 'questions';

    #[Locked]
    public ?int $responseEntryId = null;

    public function responsesTabEnabled(): bool
    {
        return false;
    }

    public function setBuilderTab(string $tab): void
    {
        if ($tab === 'responses' && ! $this->responsesTabEnabled()) {
            return;
        }

        if (! in_array($tab, ['questions', 'responses'], true)) {
            return;
        }

        $this->builderTab = $tab;

        if ($tab !== 'responses') {
            $this->responseEntryId = null;
        }
    }

    public function openResponse(int $entryId): void
    {
        if (! $this->responsesTabEnabled()) {
            return;
        }

        if ($this->templateId === null || $entryId <= 0) {
            return;
        }

        $entry = $this->formEntryService->findCaseUsageForTemplate(
            $entryId,
            (int) $this->templateId,
            (int) auth()->id(),
        );

        if ($entry === null) {
            $this->notifyError('That response could not be found.');

            return;
        }

        $this->builderTab = 'responses';
        $this->responseEntryId = $entryId;
    }

    public function closeResponseDetail(): void
    {
        $this->responseEntryId = null;
    }

    /**
     * @return Collection<int, FormEntry>
     */
    public function responseEntries(): Collection
    {
        if ($this->templateId === null) {
            return collect();
        }

        return $this->formEntryService->listCaseUsagesForTemplate(
            (int) $this->templateId,
            (int) auth()->id(),
        );
    }

    public function selectedResponseEntry(): ?FormEntry
    {
        if ($this->responseEntryId === null || $this->templateId === null) {
            return null;
        }

        $entry = $this->formEntryService->findCaseUsageForTemplate(
            (int) $this->responseEntryId,
            (int) $this->templateId,
            (int) auth()->id(),
        );

        if ($entry === null) {
            return null;
        }

        return $this->formEntryService->findWithAnswers((int) $entry->id) ?? $entry;
    }

    /**
     * @return array<int, string|array<int, string>|array<string, array<string, string>>>
     */
    public function selectedResponseAnswers(): array
    {
        $entry = $this->selectedResponseEntry();

        if ($entry === null) {
            return [];
        }

        return $this->formEntryService->decodedFillAnswers($entry);
    }

    public function responsePatientLabel(FormEntry $entry): string
    {
        $name = trim((string) ($entry->patient?->fullName() ?? ''));

        return $name !== '' ? $name : 'Unknown patient';
    }

    public function responseCaseLabel(FormEntry $entry): string
    {
        $title = trim((string) ($entry->injury?->title ?? ''));

        return $title !== '' ? $title : 'Untitled case';
    }

    public function responseFilledLabel(FormEntry $entry): string
    {
        return $this->formEntryService->entryStatusLabel($entry);
    }

    public function responseIsFilled(FormEntry $entry): bool
    {
        return $entry->filled_at !== null;
    }

    public function responseFilledChip(FormEntry $entry): string
    {
        return $this->responseIsFilled($entry) ? 'Filled' : 'Not filled';
    }

    public function responseAssignedDate(FormEntry $entry): string
    {
        return $entry->assigned_at?->format('M d, Y') ?? '—';
    }

    public function responseFilledDate(FormEntry $entry): string
    {
        return $entry->filled_at?->format('M d, Y g:i A') ?? '—';
    }

    /**
     * @return list<string>
     */
    public function responseSelectOptions(TemplateField $field): array
    {
        return $this->formEntryService->normalizeSelectOptions($field);
    }

    /**
     * @return array{min: int, max: int, step: int}
     */
    public function responseScaleConfig(TemplateField $field): array
    {
        return $this->formEntryService->normalizeScaleConfig($field);
    }

    /**
     * @return array{rows: list<array{key: string, label: string}>, columns: list<array{key: string, label: string}>, input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public function responseGridConfig(TemplateField $field): array
    {
        return $this->formEntryService->normalizeGridConfig($field);
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function responseDisplayFields(FormEntry $entry): Collection
    {
        return $this->formEntryService->visibleFields($entry);
    }
}
