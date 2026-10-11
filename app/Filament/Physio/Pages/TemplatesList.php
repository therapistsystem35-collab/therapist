<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\TemplateManagementHold;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Throwable;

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

    /**
     * Keep "Templates" highlighted on create/details SPA navigations.
     *
     * @return string|array<string>
     */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return 'filament.physio.pages.templates*';
    }

    public static function registerNavigationItems(): void
    {
        if (! TemplateManagementHold::active()) {
            parent::registerNavigationItems();

            return;
        }

        if (! static::shouldRegisterNavigation()) {
            return;
        }

        Filament::getCurrentOrDefaultPanel()->navigationItems([
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->icon(static::getNavigationIcon())
                ->sort(static::getNavigationSort())
                ->badge('Upgrading')
                ->url('#')
                ->extraAttributes(['data-nav-ghost' => 'upgrading']),
        ]);
    }

    protected static function deniesPageAccess(): bool
    {
        return TemplateManagementHold::active();
    }

    public Collection $templates;

    /** @var array<int, array{isActive: bool, canHardDelete: bool}> */
    public array $templateRowFlags = [];

    #[Locked]
    public ?int $pendingTemplateId = null;

    public bool $showActionModal = false;

    protected TemplateService $templateService;

    public function boot(TemplateService $templateService): void
    {
        $this->templateService = $templateService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
        $this->authorize('viewAny', Template::class);

        $this->templates = new Collection;
        $this->loadTemplates();
    }

    public function loadTemplates(): void
    {
        $therapistId = (int) auth()->id();
        $this->templates = $this->templateService->listVisibleToTherapist($therapistId);
        $this->templateRowFlags = $this->templateService->templateRowFlags($therapistId, $this->templates);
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

    public function editUrlFor(Template $template): string
    {
        return EditTemplate::getUrl(['template_id' => EncryptedId::encode((int) $template->id)], panel: 'physio');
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

        try {
            if ($template->type === TemplateType::System) {
                if ($this->isSystemTemplateHidden($template)) {
                    $this->templateService->unhideSystemTemplateForTherapist($template, (int) auth()->id());
                    $this->notifySuccess('Template activated.');
                } else {
                    $this->templateService->hideSystemTemplateForTherapist($template, (int) auth()->id());
                    $this->notifySuccess('Template deactivated.');
                }
            } elseif (! $this->isActiveForTherapist($template)) {
                $this->authorize('update', $template);
                $this->templateService->activateTemplate($template, (int) auth()->id());
                $this->notifySuccess('Template activated.');
            } elseif ($this->templateService->canHardDelete($template)) {
                $this->authorize('delete', $template);
                $this->templateService->deleteCustomTemplate($template);
                $this->notifySuccess('Template deleted.');
            } else {
                $this->authorize('update', $template);
                $this->templateService->deactivateTemplate($template, (int) auth()->id());
                $this->notifySuccess('Template deactivated.');
            }
        } catch (Throwable $throwable) {
            $this->notifyTemplateActionFailure($throwable);

            return;
        }

        $this->closeActionModal();
        $this->loadTemplates();
    }

    public function isActiveForTherapist(Template $template): bool
    {
        $templateId = (int) $template->id;

        if (isset($this->templateRowFlags[$templateId])) {
            return $this->templateRowFlags[$templateId]['isActive'];
        }

        return $this->templateService->isActiveForTherapist($template, (int) auth()->id());
    }

    public function isSystemTemplateHidden(Template $template): bool
    {
        return $this->templateService->isSystemTemplateHiddenForTherapist($template, (int) auth()->id());
    }

    public function canHardDelete(Template $template): bool
    {
        $templateId = (int) $template->id;

        if (isset($this->templateRowFlags[$templateId])) {
            return $this->templateRowFlags[$templateId]['canHardDelete'];
        }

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
            : 'You can only edit custom templates you created.';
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

    private function notifyTemplateActionFailure(Throwable $throwable): void
    {
        $message = trim($throwable->getMessage());

        $this->notifyError($message !== '' ? $message : 'Template action could not be completed.');
    }
}
