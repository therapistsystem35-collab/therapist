<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Templates\Actions\CreateFormEntryAction;
use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\FormEntry;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

trait ManagesTemplateAssessments
{
    public Collection $assessments;

    public bool $showTemplatePickerModal = false;

    public bool $showFillFormModal = false;

    /**
     * #[Locked] — security identifier. selectTemplate() resolves a
     * template, validates its availability for the current therapist
     * and assessment level, then writes this property. The submit
     * path reads it back via buildFormEntryData() to attach the
     * entry to the right template. A tampered Livewire payload that
     * rewrote this id mid-flow could otherwise let a therapist
     * submit form data against a template they were never authorised
     * to use.
     */
    #[Locked]
    public ?int $selectedTemplateId = null;

    public ?string $selectedTemplateName = null;

    /**
     * @var array{system: \Illuminate\Support\Collection<int, \App\Domains\Templates\Models\Template>|array<int, mixed>, custom: \Illuminate\Support\Collection<int, \App\Domains\Templates\Models\Template>|array<int, mixed>}
     */
    public array $templateTemplates = ['system' => [], 'custom' => []];

    /** @var array<int, array<string, mixed>> */
    public array $formFields = [];

    /** @var array<int, string> */
    public array $formAnswers = [];

    /**
     * #[Locked] — security identifier. Set only by viewEntry() once
     * the entry has been resolved via the service. The view-entry
     * modal reads the live FormEntry through the computed property
     * below; the model itself is never on a public property.
     */
    #[Locked]
    public ?int $viewingEntryId = null;

    abstract protected function assessmentLevel(): string;

    abstract protected function fetchAssessments(): Collection;

    abstract protected function buildFormEntryData(): CreateFormEntryData;

    protected function initializeAssessments(): void
    {
        $this->assessments = new Collection;
        $this->loadAssessments();
    }

    public function loadAssessments(): void
    {
        $this->assessments = $this->fetchAssessments();
    }

    /**
     * Computed FormEntry — re-fetched on every render so the
     * Livewire snapshot never carries the full Eloquent model
     * (which would be both bloated and tamperable).
     */
    public function getViewingEntryProperty(): ?FormEntry
    {
        if ($this->viewingEntryId === null) {
            return null;
        }

        return app(IFormEntryService::class)
            ->findWithAnswers((int) $this->viewingEntryId);
    }

    public function openTemplatePicker(): void
    {
        $templates = app(ITemplateService::class)
            ->getAvailableTemplates((int) auth()->id(), $this->assessmentLevel());

        $this->templateTemplates = [
            'system' => $templates['system'],
            'custom' => $templates['custom'],
        ];
        $this->showTemplatePickerModal = true;
    }

    public function closeTemplatePicker(): void
    {
        $this->showTemplatePickerModal = false;
    }

    public function selectTemplate(int $templateId): void
    {
        $template = app(ITemplateService::class)->findWithFields($templateId);

        if ($template === null) {
            return;
        }

        $this->selectedTemplateId = $templateId;
        $this->selectedTemplateName = $template->name;
        $this->formFields = $template->fields->toArray();
        $this->formAnswers = $template->fields
            ->mapWithKeys(fn ($field): array => [(int) $field->id => ''])
            ->all();
        $this->showTemplatePickerModal = false;
        $this->showFillFormModal = true;
    }

    public function closeFillForm(): void
    {
        $this->showFillFormModal = false;
        $this->selectedTemplateId = null;
        $this->selectedTemplateName = null;
        $this->formFields = [];
        $this->formAnswers = [];
    }

    public function submitAssessment(): void
    {
        if ($this->selectedTemplateId === null) {
            return;
        }

        app(CreateFormEntryAction::class)->execute($this->buildFormEntryData());

        $this->closeFillForm();
        $this->loadAssessments();
        $this->dispatch('notify', message: 'Assessment saved.');
    }

    public function viewEntry(int $entryId): void
    {
        $this->viewingEntryId = $entryId;
    }

    public function closeViewEntry(): void
    {
        $this->viewingEntryId = null;
    }
}
