<?php

declare(strict_types=1);

namespace App\Filament\Physio\Templates;

use App\Filament\Physio\Pages\TemplatesList;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class EditTemplate extends Page
{
    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'templates/create';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.physio.templates.edit-template';

    public function getTitle(): string
    {
        return 'Create template';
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
                'label' => 'Create template',
                'url' => null,
            ],
        ];
    }

    public function previewUrl(): string
    {
        return PreviewTemplate::getUrl(panel: 'physio');
    }
}
