<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Filament\Physio\Pages\TemplatesList;
use App\Filament\Physio\Support\DummyPhysioTemplateCatalog;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;

class TemplateDetails extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.template-details';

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
        $name = trim((string) ($this->template['name'] ?? ''));

        return $name !== '' ? $name : 'Template details';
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

    public function detailsUrlFor(string $templateKey): string
    {
        return self::getUrl(['template' => $templateKey], panel: 'physio');
    }

    public function editUrl(): string
    {
        return EditTemplate::getUrl(['template' => $this->templateKey], panel: 'physio');
    }

    public function previewUrl(): string
    {
        return PreviewTemplate::getUrl(['template' => $this->templateKey], panel: 'physio');
    }
}
