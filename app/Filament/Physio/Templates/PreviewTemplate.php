<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Support\DummyPhysioTemplateCatalog;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

class PreviewTemplate extends Page
{
    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/preview';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.preview-template';

    #[Locked]
    public string $templateKey = '';

    /**
     * @var array{
     *     key: string,
     *     name: string,
     *     description: string,
     *     icon: string,
     *     icon_tone: string,
     *     question_count: int,
     *     response_count: int,
     *     updated_label: string,
     *     questions: list<array{
     *         order: int,
     *         title: string,
     *         type: string,
     *         type_class: string,
     *         options: list<string>
     *     }>
     * }
     */
    public array $template = [];

    public function mount(): void
    {
        $key = trim((string) request()->query('template', DummyPhysioTemplateCatalog::defaultKey()));

        if ($key === '') {
            $key = DummyPhysioTemplateCatalog::defaultKey();
        }

        $template = DummyPhysioTemplateCatalog::find($key);

        abort_unless($template !== null, 404);

        $this->templateKey = $key;
        $this->template = $template;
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

        if ($this->isFromCreateFlow()) {
            $items[] = [
                'label' => 'Create template',
                'url' => EditTemplate::getUrl(panel: 'physio'),
            ];
        } else {
            $items[] = [
                'label' => $this->template['name'] ?? 'Template details',
                'url' => TemplateDetails::getUrl(['template' => $this->templateKey], panel: 'physio'),
            ];
        }

        $items[] = [
            'label' => 'Preview',
            'url' => null,
        ];

        return $items;
    }

    public function backUrl(): string
    {
        if ($this->isFromCreateFlow()) {
            return EditTemplate::getUrl(panel: 'physio');
        }

        return EditTemplate::getUrl(['template' => $this->templateKey], panel: 'physio');
    }

    public function isFromCreateFlow(): bool
    {
        return ! request()->has('template');
    }

    public function templateName(): string
    {
        return trim((string) ($this->template['name'] ?? '')) !== ''
            ? (string) $this->template['name']
            : 'Patient intake form';
    }

    public function templateDescription(): string
    {
        return trim((string) ($this->template['description'] ?? '')) !== ''
            ? (string) $this->template['description']
            : 'See how patients will experience this form before publishing it.';
    }
}
