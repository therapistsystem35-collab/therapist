<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Templates\EditTemplate;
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

    protected static string|\UnitEnum|null $navigationGroup = 'Clinical';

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
        return TemplateDetails::getUrl(['template_id' => EncryptedId::encode((int) $template->id)], panel: 'physio');
    }

    public function editUrlFor(Template $template): string
    {
        return EditTemplate::getUrl(['template_id' => EncryptedId::encode((int) $template->id)], panel: 'physio');
    }

    public function previewUrlFor(Template $template): string
    {
        return $this->detailsUrlFor($template);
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

        if ($template->type === TemplateType::System) {
            if ($this->isSystemTemplateHidden($template)) {
                $this->templateService->unhideSystemTemplateForTherapist($template, (int) auth()->id());
                $this->notifySuccess('Template activated.');
            } else {
                $this->templateService->hideSystemTemplateForTherapist($template, (int) auth()->id());
                $this->notifySuccess('Template deactivated.');
            }

            $this->closeActionModal();
            $this->loadTemplates();

            return;
        }

        if (! $this->isActiveForTherapist($template)) {
            $this->templateService->activateTemplate($template, (int) auth()->id());
            $this->notifySuccess('Template activated.');
            $this->closeActionModal();
            $this->loadTemplates();

            return;
        }

        if ($this->templateService->canHardDelete($template)) {
            $this->templateService->deleteCustomTemplate($template);
            $this->notifySuccess('Template deleted.');
        } else {
            $this->templateService->deactivateTemplate($template, (int) auth()->id());
            $this->notifySuccess('Template deactivated.');
        }

        $this->closeActionModal();
        $this->loadTemplates();
    }

    public function isActiveForTherapist(Template $template): bool
    {
        return $this->templateService->isActiveForTherapist($template, (int) auth()->id());
    }

    public function isSystemTemplateHidden(Template $template): bool
    {
        return $this->templateService->isSystemTemplateHiddenForTherapist($template, (int) auth()->id());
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
        return true;
    }

    public function contextualActionLabel(Template $template): string
    {
        if (! $this->isActiveForTherapist($template)) {
            return 'Activate';
        }

        if ($template->type === TemplateType::System) {
            return 'Deactivate';
        }

        return $this->canHardDelete($template) ? 'Delete' : 'Deactivate';
    }

    public function contextualActionDisabled(Template $template): bool
    {
        return false;
    }

    public function contextualActionDisabledReason(Template $template): ?string
    {
        return null;
    }

    public function contextualActionHeading(): string
    {
        $template = $this->pendingTemplate();

        if ($template === null) {
            return 'Template action';
        }

        if (! $this->isActiveForTherapist($template)) {
            return 'Activate template?';
        }

        if ($template->type === TemplateType::System) {
            return 'Deactivate template?';
        }

        return $this->canHardDelete($template)
            ? 'Delete template?'
            : 'Deactivate template?';
    }

    public function contextualActionSubjectName(): ?string
    {
        $template = $this->pendingTemplate();

        if ($template === null) {
            return null;
        }

        $name = trim((string) $template->name);

        return $name !== '' ? $name : null;
    }

    public function contextualActionBody(): string
    {
        $template = $this->pendingTemplate();

        if ($template === null) {
            return 'Confirm this template action.';
        }

        if (! $this->isActiveForTherapist($template)) {
            return 'This template will appear again when assigning forms to patients.';
        }

        if ($template->type === TemplateType::System) {
            return 'This shared template will stay in your library as inactive and will no longer appear when assigning forms to patients. Existing case entries are not affected.';
        }

        if ($this->canHardDelete($template)) {
            return 'This action cannot be undone. The template has no filled entries yet, so it will be permanently deleted from your library.';
        }

        return 'Existing filled entries stay intact, but this template will no longer appear when assigning forms to patients.';
    }

    public function contextualActionIsDelete(): bool
    {
        $template = $this->pendingTemplate();

        if ($template === null) {
            return false;
        }

        return $this->isActiveForTherapist($template)
            && $template->type !== TemplateType::System
            && $this->canHardDelete($template);
    }

    public function contextualActionConfirmLabel(): string
    {
        return $this->contextualActionIsDelete() ? 'Delete' : 'Confirm';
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
        return $this->isActiveForTherapist($template) ? 'Active' : 'Inactive';
    }

    public function templateStatusVariant(Template $template): string
    {
        return $this->isActiveForTherapist($template) ? 'active' : 'inactive';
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
