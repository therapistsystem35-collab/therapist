<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Filament\Physio\Support\DummyPhysioTemplateCatalog;
use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Physio\Templates\EditTemplate;
use App\Filament\Physio\Templates\PreviewTemplate;
use App\Filament\Physio\Templates\TemplateDetails;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class TemplatesList extends Page
{
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'templates';

    protected string $view = 'filament.physio.pages.templates';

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

    /**
     * @return list<array{
     *     key: string,
     *     name: string,
     *     description: string,
     *     icon: string,
     *     icon_tone: string,
     *     question_count: int,
     *     response_count: int,
     *     updated_label: string,
     *     questions: list<array<string, mixed>>
     * }>
     */
    public function getDummyTemplates(): array
    {
        return array_values(DummyPhysioTemplateCatalog::all());
    }

    public function detailsUrlFor(string $templateKey): string
    {
        return TemplateDetails::getUrl(['template' => $templateKey], panel: 'physio');
    }

    public function editUrlFor(string $templateKey): string
    {
        return EditTemplate::getUrl(['template' => $templateKey], panel: 'physio');
    }

    public function previewUrlFor(string $templateKey): string
    {
        return PreviewTemplate::getUrl(['template' => $templateKey], panel: 'physio');
    }
}

