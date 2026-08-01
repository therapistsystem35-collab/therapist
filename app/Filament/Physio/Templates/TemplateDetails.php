<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Pages\TemplatesList;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

class TemplateDetails extends Page
{
    use NotifiesWithFilament;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.template-details';

    #[Locked]
    public int $templateId = 0;

    // Named differently from the `template` mount()/query-string parameter: Livewire hydrates
    // public properties from matching mount params on every mount, and a `?Template $template`
    // property collides with the raw int `?template=` value, throwing a TypeError.
    public ?Template $loadedTemplate = null;

    public Collection $caseUsages;

    protected ITemplateService $templateService;

    protected IFormEntryService $formEntryService;

    public function boot(ITemplateService $templateService, IFormEntryService $formEntryService): void
    {
        $this->templateService = $templateService;
        $this->formEntryService = $formEntryService;
    }

    public function mount(?int $template = null): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $templateId = $template ?? request()->integer('template');
        abort_unless($templateId > 0, 404);

        $template = $this->templateService->findVisibleToTherapist($templateId, (int) auth()->id());
        abort_unless($template !== null, 404);

        $this->templateId = $templateId;
        $this->loadedTemplate = $template;
        $this->caseUsages = new Collection;
        $this->loadCaseUsages();
    }

    public function loadCaseUsages(): void
    {
        $this->caseUsages = $this->formEntryService->listCaseUsagesForTemplate(
            $this->templateId,
            (int) auth()->id(),
        );
    }

    public function getTitle(): string
    {
        return $this->loadedTemplate?->name ?? 'Template details';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array<string, string|null>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /**
     * @return list<array{label: string, url: string|null}>
     */
    public function getPageBreadcrumbItems(): array
    {
        return [
            [
                'label' => 'Templates',
                'url' => TemplatesList::getUrl(panel: 'physio'),
            ],
            [
                'label' => $this->getTitle(),
                'url' => null,
            ],
        ];
    }

    public function editUrl(): string
    {
        return EditTemplate::getUrl(['template' => $this->templateId], panel: 'physio');
    }

    public function previewUrl(): string
    {
        return PreviewTemplate::getUrl(['template' => $this->templateId], panel: 'physio');
    }

    public function canEdit(): bool
    {
        return $this->loadedTemplate !== null
            && $this->templateService->canEditCustomTemplateMetadata($this->loadedTemplate, (int) auth()->id());
    }

    public function ownerLabel(): string
    {
        if ($this->loadedTemplate?->type === TemplateType::System) {
            return 'Shared template';
        }

        return 'My custom template';
    }

    public function appliesToLabel(): string
    {
        $labels = [];

        if ((bool) $this->loadedTemplate?->applies_to_case) {
            $labels[] = 'Case';
        }

        if ((bool) $this->loadedTemplate?->applies_to_session) {
            $labels[] = 'Session';
        }

        return $labels !== [] ? implode(', ', $labels) : 'None';
    }

    public function canToggleTemplateActive(): bool
    {
        return $this->canEdit();
    }

    public function toggleTemplateActive(): void
    {
        if ($this->loadedTemplate === null || ! $this->canToggleTemplateActive()) {
            return;
        }

        if ($this->loadedTemplate->isActive()) {
            $this->templateService->deactivateTemplate($this->loadedTemplate, (int) auth()->id());
            $this->notifySuccess('Template deactivated.');
        } else {
            $this->templateService->activateTemplate($this->loadedTemplate, (int) auth()->id());
            $this->notifySuccess('Template activated.');
        }

        $this->loadedTemplate = $this->loadedTemplate->fresh();
    }

    public function toggleCaseUsageActive(int $entryId): void
    {
        $entry = $this->caseUsages->firstWhere('id', $entryId);

        if ($entry === null) {
            return;
        }

        $wasActive = $entry->isActive();

        $this->formEntryService->setCaseUsageActive(
            $entryId,
            $this->templateId,
            (int) auth()->id(),
            ! $wasActive,
        );

        $this->notifySuccess($wasActive ? 'Case usage deactivated.' : 'Case usage activated.');
        $this->loadCaseUsages();
    }

    public function caseUsageLabel(FormEntry $entry): string
    {
        $caseTitle = trim((string) ($entry->injury?->title ?? '')) !== ''
            ? (string) $entry->injury?->title
            : 'Untitled case';

        $patientName = trim((string) ($entry->patient?->fullName() ?? '')) !== ''
            ? (string) $entry->patient?->fullName()
            : 'Unknown patient';

        return $caseTitle.' — '.$patientName;
    }

    public function caseUsageStatusLabel(FormEntry $entry): string
    {
        return $entry->isActive() ? 'Active' : 'Inactive';
    }

    public function caseUsageFillLabel(FormEntry $entry): string
    {
        return $entry->filled_at === null
            ? 'Not yet filled'
            : 'Filled '.$entry->filled_at->format('M j, Y');
    }
}
