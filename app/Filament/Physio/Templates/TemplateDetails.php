<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Enums\TemplateType;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Templates\Support\SurveyJsTemplateMapper;
use App\Filament\Concerns\NotifiesWithFilament;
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

    private const DRAFT_SESSION_KEY = 'physio.templates.builder_draft';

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

    /** @var array{name: string, description: string|null, applies_to_case: bool, applies_to_session: bool, fields: array<int, array<string, mixed>>}|null */
    public ?array $draftTemplate = null;

    public EloquentCollection $caseUsages;

    protected ITemplateService $templateService;

    protected IFormEntryService $formEntryService;

    public function boot(ITemplateService $templateService, IFormEntryService $formEntryService): void
    {
        $this->templateService = $templateService;
        $this->formEntryService = $formEntryService;
    }

    public function mount(?int $draft = null): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $this->caseUsages = new EloquentCollection;

        $isDraft = $draft !== null ? (bool) $draft : request()->boolean('draft');

        if ($isDraft) {
            $draftPayload = session()->get(self::DRAFT_SESSION_KEY);

            abort_unless(is_array($draftPayload), 404);

            $this->templateId = isset($draftPayload['templateId']) ? (int) $draftPayload['templateId'] : null;
            $this->draftTemplate = [
                'name' => (string) ($draftPayload['newTemplate_name'] ?? ''),
                'description' => $draftPayload['newTemplate_desc'] ?? null,
                'applies_to_case' => (bool) ($draftPayload['newTemplate_appliesToCase'] ?? false),
                'applies_to_session' => (bool) ($draftPayload['newTemplate_appliesToSession'] ?? false),
                'fields' => is_array($draftPayload['newTemplate_fields'] ?? null)
                    ? array_values($draftPayload['newTemplate_fields'])
                    : [],
            ];

            return;
        }

        $templateId = $this->decryptTemplateId();

        $template = $this->templateService->findVisibleToTherapist($templateId, (int) auth()->id());
        abort_unless($template !== null, 404);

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
        if ($this->isDraftPreview()) {
            return 'Preview template';
        }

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
        $items = [
            [
                'label' => 'Templates',
                'url' => TemplatesList::getUrl(panel: 'physio'),
            ],
        ];

        if ($this->isDraftPreview()) {
            $items[] = [
                'label' => $this->templateId !== null ? 'Edit template' : 'Create template',
                'url' => $this->backUrl(),
            ];
            $items[] = [
                'label' => 'Preview',
                'url' => null,
            ];

            return $items;
        }

        $items[] = [
            'label' => $this->getTitle(),
            'url' => null,
        ];

        return $items;
    }

    public function editUrl(): string
    {
        return EditTemplate::getUrl(['template_id' => EncryptedId::encode((int) $this->templateId)], panel: 'physio');
    }

    public function canEdit(): bool
    {
        if ($this->isDraftPreview()) {
            return false;
        }

        return $this->loadedTemplate !== null
            && $this->templateService->canEditCustomTemplateMetadata($this->loadedTemplate, (int) auth()->id());
    }

    public function canDelete(): bool
    {
        if ($this->isDraftPreview() || $this->loadedTemplate === null) {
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

        try {
            $this->templateService->deleteCustomTemplate($this->loadedTemplate);
        } catch (Throwable $exception) {
            $this->notifyError($exception->getMessage());

            return null;
        }

        $this->notifySuccess('Template deleted.');

        return $this->redirect(TemplatesList::getUrl(panel: 'physio'), navigate: false);
    }

    public function backLabel(): string
    {
        return 'Back to builder';
    }

    public function backUrl(): string
    {
        $parameters = ['draft' => 1];

        if ($this->templateId !== null) {
            $parameters['template_id'] = EncryptedId::encode($this->templateId);
        }

        return EditTemplate::getUrl($parameters, panel: 'physio');
    }

    public function templateName(): string
    {
        if ($this->draftTemplate !== null) {
            return trim((string) $this->draftTemplate['name']) !== ''
                ? (string) $this->draftTemplate['name']
                : 'Untitled template';
        }

        return $this->loadedTemplate?->name ?? 'Template preview';
    }

    public function templateDescription(): string
    {
        if ($this->draftTemplate !== null) {
            $description = trim((string) ($this->draftTemplate['description'] ?? ''));

            return $description !== '' ? $description : 'No description provided yet.';
        }

        return trim((string) ($this->loadedTemplate?->desc ?? '')) !== ''
            ? (string) $this->loadedTemplate?->desc
            : 'No description provided yet.';
    }

    /**
     * @return Collection<int, TemplateField>|Collection<int, object>
     */
    public function previewFields(): Collection
    {
        if ($this->draftTemplate !== null) {
            return collect($this->draftTemplate['fields'] ?? [])->map(function (array $field): object {
                return (object) [
                    'label' => (string) ($field['label'] ?? ''),
                    'type' => (string) ($field['type'] ?? TemplateFieldType::Text->value),
                    'required' => (bool) ($field['required'] ?? false),
                    'option_json' => $this->draftOptionJson($field),
                ];
            });
        }

        return $this->loadedTemplate?->fields ?? collect();
    }

    public function isDraftPreview(): bool
    {
        return $this->draftTemplate !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function previewSurveySchema(): array
    {
        if ($this->draftTemplate !== null) {
            return (new SurveyJsTemplateMapper)->fromBuilderRows(
                is_array($this->draftTemplate['fields'] ?? null) ? $this->draftTemplate['fields'] : [],
                $this->templateName(),
            );
        }

        $fields = ($this->loadedTemplate?->fields ?? collect())
            ->map(static fn (TemplateField $field): array => [
                'id' => (int) $field->id,
                'label' => (string) $field->label,
                'type' => (string) $field->type,
                'required' => (bool) $field->required,
                'option_json' => is_array($field->option_json) ? $field->option_json : null,
            ])
            ->values()
            ->all();

        return (new SurveyJsTemplateMapper)->fromDraftFields($fields, $this->templateName());
    }

    /**
     * @param  TemplateField|object  $field
     * @return list<string>
     */
    public function previewOptionsForField(object $field): array
    {
        if ($field instanceof TemplateField) {
            return app(FormEntryService::class)->normalizeSelectOptions($field);
        }

        $optionJson = is_array($field->option_json ?? null) ? $field->option_json : [];

        return array_values(array_filter(
            array_map(static fn ($option): string => (string) $option, $optionJson['options'] ?? []),
            static fn (string $option): bool => $option !== '',
        ));
    }

    /**
     * @param  TemplateField|object  $field
     * @return array{rows: list<array{key: string, label: string}>, columns: list<array{key: string, label: string}>, input: array{type: string, min: int, max: int, suffix: string|null}}
     */
    public function previewGridForField(object $field): array
    {
        if ($field instanceof TemplateField) {
            return app(FormEntryService::class)->normalizeGridConfig($field);
        }

        return [
            'rows' => [],
            'columns' => [],
            'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null],
        ];
    }

    /**
     * @param  TemplateField|object  $field
     * @return array{min: int, max: int, step: int}|null
     */
    public function previewScaleForField(object $field): ?array
    {
        if ($field instanceof TemplateField) {
            return app(FormEntryService::class)->normalizeScaleConfig($field);
        }

        $optionJson = is_array($field->option_json ?? null) ? $field->option_json : null;

        if ($optionJson === null) {
            return null;
        }

        return [
            'min' => (int) ($optionJson['min'] ?? 0),
            'max' => (int) ($optionJson['max'] ?? 10),
            'step' => max(1, (int) ($optionJson['step'] ?? 1)),
        ];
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
        if ($this->loadedTemplate === null || $this->isDraftPreview()) {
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

    public function toggleCaseUsageActive(int $entryId): void
    {
        if ($this->templateId === null) {
            return;
        }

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

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>|null
     */
    private function draftOptionJson(array $field): ?array
    {
        $type = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));

        if ($type?->bearsOptions()) {
            return [
                'options' => array_values(array_filter(
                    array_map(static fn ($option): string => trim((string) $option), $field['options'] ?? []),
                    static fn (string $option): bool => $option !== '',
                )),
            ];
        }

        if ($type?->bearsScaleConfig()) {
            return [
                'min' => (int) ($field['scale_min'] ?? 0),
                'max' => (int) ($field['scale_max'] ?? 10),
                'step' => max(1, (int) ($field['scale_step'] ?? 1)),
            ];
        }

        return null;
    }
}
