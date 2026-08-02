<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\PreviewTemplate;
use App\Filament\Physio\Templates\TemplateDetails;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

class TemplatesList extends Page
{
    use NotifiesWithFilament;
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'templates';

    protected string $view = 'filament.physio.pages.templates';

    public Collection $templates;

    #[Locked]
    public ?int $pendingTemplateId = null;

    public bool $showActionModal = false;

    protected ITemplateService $templateService;

    public function boot(ITemplateService $templateService): void
    {
        $this->templateService = $templateService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->templates = new Collection;
        $this->loadTemplates();
    }

    public function loadTemplates(): void
    {
        $this->templates = $this->templateService->listVisibleToTherapist((int) auth()->id());
    }

    public function getTitle(): string
    {
        return 'Templates';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function detailsUrlFor(Template $template): string
    {
        return TemplateDetails::getUrl(['template' => (int) $template->id], panel: 'physio');
    }

    public function editUrlFor(Template $template): string
    {
        return EditTemplate::getUrl(['template' => (int) $template->id], panel: 'physio');
    }

    public function previewUrlFor(Template $template): string
    {
        return PreviewTemplate::getUrl(['template' => (int) $template->id], panel: 'physio');
    }

    public function confirmTemplateAction(int $templateId): void
    {
        $template = $this->findVisibleTemplate($templateId);

        if ($template === null || ! $this->hasContextualAction($template)) {
            return;
        }

        $this->pendingTemplateId = $templateId;
        $this->showActionModal = true;
    }

    public function closeActionModal(): void
    {
        $this->pendingTemplateId = null;
        $this->showActionModal = false;
    }

    public function performTemplateAction(): void
    {
        if ($this->pendingTemplateId === null) {
            return;
        }

        $template = $this->findVisibleTemplate($this->pendingTemplateId);

        if ($template === null) {
            $this->closeActionModal();

            return;
        }

        if ($this->templateService->canHardDelete($template)) {
            $this->templateService->deleteCustomTemplate($template);
            $this->notifySuccess('Template deleted.');
        } else {
            if (! $template->isActive()) {
                $this->notifyWarning('Template is already inactive.');
                $this->closeActionModal();

                return;
            }

            $this->templateService->deactivateTemplate($template, (int) auth()->id());
            $this->notifySuccess('Template deactivated.');
        }

        $this->closeActionModal();
        $this->loadTemplates();
    }

    public function canHardDelete(Template $template): bool
    {
        return $this->templateService->canHardDelete($template);
    }

    public function canEditTemplate(Template $template): bool
    {
        return $this->templateService->canEditCustomTemplateMetadata($template, (int) auth()->id());
    }

    public function editDisabledReason(Template $template): ?string
    {
        if ($this->canEditTemplate($template)) {
            return null;
        }

        return $template->type === TemplateType::System
            ? "Shared templates are managed by the clinic and can't be edited."
            : "You can only edit custom templates you created.";
    }

    public function hasContextualAction(Template $template): bool
    {
        return $template->type === TemplateType::Custom;
    }

    public function contextualActionLabel(Template $template): string
    {
        if (! $this->hasContextualAction($template)) {
            return 'Deactivate';
        }

        return $this->canHardDelete($template) ? 'Delete' : 'Deactivate';
    }

    public function contextualActionDisabled(Template $template): bool
    {
        if (! $this->hasContextualAction($template)) {
            return true;
        }

        return ! $this->canHardDelete($template) && ! $template->isActive();
    }

    public function contextualActionDisabledReason(Template $template): ?string
    {
        if (! $this->hasContextualAction($template)) {
            return "Shared templates are managed by the clinic and can't be deleted or deactivated here.";
        }

        if ($this->contextualActionDisabled($template)) {
            return 'This template is already inactive.';
        }

        return null;
    }

    public function contextualActionHeading(): string
    {
        $template = $this->pendingTemplate();

        if ($template === null) {
            return 'Template action';
        }

        return $this->canHardDelete($template)
            ? 'Delete template'
            : 'Deactivate template';
    }

    public function contextualActionBody(): string
    {
        $template = $this->pendingTemplate();

        if ($template === null) {
            return 'Confirm this template action.';
        }

        if ($this->canHardDelete($template)) {
            return 'This template has no filled entries yet, so it will be permanently deleted.';
        }

        return 'Existing filled entries stay intact, but this template will no longer appear in future assessment pickers.';
    }

    /**
     * @return list<array{label: string, variant: string}>
     */
    public function templateCategoryBadges(Template $template): array
    {
        $badges = [];

        if ((bool) $template->applies_to_case) {
            $badges[] = ['label' => 'Case', 'variant' => 'case'];
        }

        if ((bool) $template->applies_to_session) {
            $badges[] = ['label' => 'Session', 'variant' => 'session'];
        }

        return $badges !== [] ? $badges : [['label' => 'None', 'variant' => 'none']];
    }

    public function templateOwnerLabel(Template $template): string
    {
        return $template->type === TemplateType::System
            ? 'Shared template'
            : 'My custom template';
    }

    public function templateStatusLabel(Template $template): string
    {
        return $template->isActive() ? 'Active' : 'Inactive';
    }

    public function templateStatusVariant(Template $template): string
    {
        return $template->isActive() ? 'active' : 'inactive';
    }

    public function templateQuestionCount(Template $template): int
    {
        return (int) ($template->fields_count ?? $template->fields->count());
    }

    public function templateIcon(Template $template): string
    {
        return (bool) $template->applies_to_session && ! (bool) $template->applies_to_case
            ? 'heroicon-o-chart-bar'
            : 'heroicon-o-document-text';
    }

    private function findVisibleTemplate(int $templateId): ?Template
    {
        $template = $this->templates->firstWhere('id', $templateId);

        if ($template instanceof Template) {
            return $template;
        }

        return $this->templateService->findVisibleToTherapist($templateId, (int) auth()->id());
    }

    private function pendingTemplate(): ?Template
    {
        if ($this->pendingTemplateId === null) {
            return null;
        }

        return $this->findVisibleTemplate($this->pendingTemplateId);
    }
}
