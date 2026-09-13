<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Support\TemplateAnswerValidator;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Pages\TemplatesList;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Throwable;

class TemplateDetails extends Page
{
    use DecryptsRouteIds;
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.template-details';

    #[Locked]
    public ?int $templateId = null;

    // Named differently from the `template` mount()/query-string parameter: Livewire hydrates
    // public properties from matching mount params on every mount, and a `?Template $template`
    // property collides with the raw int `?template=` value, throwing a TypeError.
    public ?Template $loadedTemplate = null;

    public EloquentCollection $caseUsages;

    protected TemplateService $templateService;

    protected FormEntryService $formEntryService;

    public function boot(TemplateService $templateService, FormEntryService $formEntryService): void
    {
        $this->templateService = $templateService;
        $this->formEntryService = $formEntryService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->caseUsages = new EloquentCollection;

        $templateId = $this->decryptTemplateId();

        $template = $this->templateService->findVisibleToTherapist($templateId, (int) auth()->id());
        abort_unless($template !== null, 404);
        $this->authorize('view', $template);

        $this->templateId = $templateId;
        $this->loadedTemplate = $template;
        $this->loadCaseUsages();
    }

    public function loadCaseUsages(): void
    {
        if ($this->templateId === null || $this->templateId <= 0) {
            $this->caseUsages = new EloquentCollection;

            return;
        }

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
        return EditTemplate::getUrl(['template_id' => EncryptedId::encode((int) $this->templateId)], panel: 'physio');
    }

    public function canEdit(): bool
    {
        return $this->loadedTemplate !== null
            && $this->templateService->canEditCustomTemplateMetadata($this->loadedTemplate, (int) auth()->id());
    }

    public function canDelete(): bool
    {
        if ($this->loadedTemplate === null) {
            return false;
        }

        return $this->canEdit()
            && $this->templateService->canHardDelete($this->loadedTemplate);
    }

    public function deleteTemplate()
    {
        if (! $this->canDelete() || $this->loadedTemplate === null) {
            return null;
        }

        $this->authorize('delete', $this->loadedTemplate);

        try {
            $this->templateService->deleteCustomTemplate($this->loadedTemplate);
        } catch (Throwable $exception) {
            report($exception);
            $this->notifyError($exception->getMessage());

            return null;
        }

        $this->notifySuccess('Template deleted.');

        return $this->redirect(TemplatesList::getUrl(panel: 'physio'), navigate: false);
    }

    public function templateName(): string
    {
        return $this->loadedTemplate?->name ?? 'Template preview';
    }

    public function templateDescription(): string
    {
        return trim((string) ($this->loadedTemplate?->desc ?? '')) !== ''
            ? (string) $this->loadedTemplate?->desc
            : 'No description provided yet.';
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function previewFields(): Collection
    {
        return $this->loadedTemplate?->fields ?? collect();
    }

    /**
     * @param  TemplateField|object  $field
     * @return list<string>
     */
    public function previewOptionsForField(object $field): array
    {
        return TemplateAnswerValidator::normalizeSelectOptions($this->optionJsonForPreviewField($field));
    }

    /**
     * @param  TemplateField|object  $field
     * @return array{rows: list<array{key: string, label: string}>, columns: list<array{key: string, label: string}>, input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public function previewGridForField(object $field): array
    {
        return TemplateAnswerValidator::normalizeGridConfig($this->optionJsonForPreviewField($field));
    }

    /**
     * @param  TemplateField|object  $field
     * @return array{min: int, max: int, step: int}
     */
    public function previewScaleForField(object $field): array
    {
        return TemplateAnswerValidator::normalizeScaleConfig($this->optionJsonForPreviewField($field));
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

    public function isActiveForTherapist(): bool
    {
        if ($this->loadedTemplate === null) {
            return false;
        }

        return $this->templateService->isActiveForTherapist($this->loadedTemplate, (int) auth()->id());
    }

    public function canToggleTemplateActive(): bool
    {
        if ($this->loadedTemplate === null) {
            return false;
        }

        if ($this->loadedTemplate->type === TemplateType::System) {
            return true;
        }

        return $this->canEdit();
    }

    public function toggleTemplateActive(): void
    {
        if ($this->loadedTemplate === null || ! $this->canToggleTemplateActive()) {
            return;
        }

        if ($this->loadedTemplate->type === TemplateType::System) {
            if ($this->templateService->isSystemTemplateHiddenForTherapist($this->loadedTemplate, (int) auth()->id())) {
                $this->templateService->unhideSystemTemplateForTherapist($this->loadedTemplate, (int) auth()->id());
                $this->notifySuccess('Template activated.');
            } else {
                $this->templateService->hideSystemTemplateForTherapist($this->loadedTemplate, (int) auth()->id());
                $this->notifySuccess('Template deactivated.');
            }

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

    /**
     * @param  TemplateField|object  $field
     * @return array<string, mixed>|null
     */
    private function optionJsonForPreviewField(object $field): ?array
    {
        return is_array($field->option_json ?? null) ? $field->option_json : null;
    }

    protected static function navigationVisibleByDefault(): bool
    {
        return false;
    }
}
