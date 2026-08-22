<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Core\Support\Traits\DecryptsRouteIds;
use App\Domains\Templates\Enums\TemplateFieldType;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Filament\Physio\Pages\TemplatesList;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

class PreviewTemplate extends Page
{
    use DecryptsRouteIds;

    private const DRAFT_SESSION_KEY = 'physio.templates.builder_draft';

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/preview';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.preview-template';

    #[Locked]
    public ?int $templateId = null;

    // Named differently from the `template` mount() parameter: Livewire hydrates public
    // properties from matching mount params on every mount, and a `?Template $template`
    // property collides with the raw int `?template=` value, throwing a TypeError.
    public ?Template $loadedTemplate = null;

    /** @var array{name: string, description: string|null, applies_to_case: bool, applies_to_session: bool, fields: array<int, array<string, mixed>>}|null */
    public ?array $draftTemplate = null;

    protected ITemplateService $templateService;

    public function boot(ITemplateService $templateService): void
    {
        $this->templateService = $templateService;
    }

    public function mount(?int $draft = null): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $isDraft = $draft !== null ? (bool) $draft : request()->boolean('draft');

        if ($isDraft) {
            $draft = session()->get(self::DRAFT_SESSION_KEY);

            abort_unless(is_array($draft), 404);

            $this->templateId = isset($draft['templateId']) ? (int) $draft['templateId'] : null;
            $this->draftTemplate = [
                'name' => (string) ($draft['newTemplate_name'] ?? ''),
                'description' => $draft['newTemplate_desc'] ?? null,
                'applies_to_case' => (bool) ($draft['newTemplate_appliesToCase'] ?? false),
                'applies_to_session' => (bool) ($draft['newTemplate_appliesToSession'] ?? false),
                'fields' => is_array($draft['newTemplate_fields'] ?? null)
                    ? array_values($draft['newTemplate_fields'])
                    : [],
            ];

            return;
        }

        $templateId = $this->decryptTemplateId();

        $template = $this->templateService->findVisibleToTherapist($templateId, (int) auth()->id());
        abort_unless($template !== null, 404);

        $this->templateId = $templateId;
        $this->loadedTemplate = $template;
    }

    public function getTitle(): string
    {
        return 'Preview template';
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
        } elseif ($this->loadedTemplate !== null) {
            $items[] = [
                'label' => $this->loadedTemplate->name,
                'url' => TemplateDetails::getUrl(['template_id' => EncryptedId::encode($this->templateId)], panel: 'physio'),
            ];
        }

        $items[] = [
            'label' => 'Preview',
            'url' => null,
        ];

        return $items;
    }

    public function backLabel(): string
    {
        if ($this->isDraftPreview()) {
            return 'Back to builder';
        }

        if (
            $this->loadedTemplate !== null
            && $this->templateService->canEditCustomTemplateMetadata($this->loadedTemplate, (int) auth()->id())
        ) {
            return 'Back to builder';
        }

        return 'Back to details';
    }

    public function backUrl(): string
    {
        if ($this->isDraftPreview()) {
            $parameters = ['draft' => 1];

            if ($this->templateId !== null) {
                $parameters['template_id'] = EncryptedId::encode($this->templateId);
            }

            return EditTemplate::getUrl($parameters, panel: 'physio');
        }

        if (
            $this->loadedTemplate !== null
            && ! $this->templateService->canEditCustomTemplateMetadata($this->loadedTemplate, (int) auth()->id())
        ) {
            return TemplateDetails::getUrl(['template_id' => EncryptedId::encode($this->templateId)], panel: 'physio');
        }

        return EditTemplate::getUrl(['template_id' => EncryptedId::encode($this->templateId)], panel: 'physio');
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
     * @param  TemplateField|object  $field
     * @return list<string>
     */
    public function previewOptionsForField(object $field): array
    {
        if ($field instanceof TemplateField) {
            return app(\App\Domains\Templates\Services\FormEntryService::class)->normalizeSelectOptions($field);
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
            return app(\App\Domains\Templates\Services\FormEntryService::class)->normalizeGridConfig($field);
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
            return app(\App\Domains\Templates\Services\FormEntryService::class)->normalizeScaleConfig($field);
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
