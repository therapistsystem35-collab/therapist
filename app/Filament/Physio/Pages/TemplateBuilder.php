<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class TemplateBuilder extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?string $navigationLabel = 'Template Builder';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'template-builder';

    protected static bool $shouldRegisterNavigation = false;

    public function getTitle(): string
    {
        return 'Template Builder';
    }

    public function getSubheading(): ?string
    {
        return 'Initial Assessment';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // SECTION 1 — BUILDER HEADER
            Section::make()
                ->contained()
                ->schema([
                    Grid::make(['default' => 1, 'lg' => 2])
                        ->schema([
                            Grid::make(1)->schema([
                                Text::make('Initial Assessment')
                                    ->size(TextSize::Large)
                                    ->weight(FontWeight::Bold),
                                Html::make(fn () => '<span class="fi-badge fi-badge-gray fi-badge-sm inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium mt-1">Draft</span>'),
                            ]),
                            Html::make(fn () => $this->renderBuilderHeaderActions()),
                        ])
                        ->columns(['default' => 1, 'lg' => 2]),
                ]),

            // SECTION 5 — PREVIEW MODE TOGGLE (above main layout)
            Section::make()
                ->schema([
                    Html::make(fn () => $this->renderViewModeToggle()),
                ]),

            // SECTIONS 2, 3, 4 — THREE COLUMN LAYOUT
            Grid::make(['default' => 1, 'xl' => 12])
                ->schema([
                    // SECTION 2 — FIELD LIBRARY (left sidebar)
                    Grid::make(1)->columnSpan(['default' => 1, 'xl' => 3])->schema([
                        Section::make('Field Library')
                            ->contained()
                            ->description('Drag or click to add fields.')
                            ->schema($this->getFieldLibrarySchema()),
                    ]),
                    // SECTION 3 — BUILDER CANVAS (center)
                    Grid::make(1)->columnSpan(['default' => 1, 'xl' => 6])->schema([
                        Section::make('Builder Canvas')
                            ->contained()
                            ->description('Build your form below.')
                            ->schema($this->getBuilderCanvasSchema()),
                    ]),
                    // SECTION 4 — FIELD SETTINGS (right sidebar)
                    Grid::make(1)->columnSpan(['default' => 1, 'xl' => 3])->schema([
                        Section::make('Field Settings')
                            ->contained()
                            ->description('Select a field to edit.')
                            ->schema($this->getFieldSettingsSchema()),
                    ]),
                ]),
        ]);
    }

    protected function renderBuilderHeaderActions(): string
    {
        $svg = fn (string $path) => '<svg class="fi-btn-icon shrink-0" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="' . $path . '"/></svg>';
        $eye = 'M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z';
        $folder = 'M19.5 21a3 3 0 003-3v-4.5a3 3 0 00-3-3h-15a3 3 0 00-3 3V18a3 3 0 003 3h15z';
        $globe = 'M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418';

        return '<div class="flex flex-wrap items-center justify-end gap-2">'
            . '<button type="button" class="fi-btn fi-btn-color-gray fi-btn-size-sm fi-btn-outline gap-1.5 px-3 py-2 text-sm inline-flex items-center font-semibold rounded-lg">' . $svg($eye) . ' Preview</button>'
            . '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm fi-btn-outline gap-1.5 px-3 py-2 text-sm inline-flex items-center font-semibold rounded-lg">' . $svg($folder) . ' Save Template</button>'
            . '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm gap-1.5 px-3 py-2 text-sm inline-flex items-center font-semibold rounded-lg bg-primary-600 text-white">' . $svg($globe) . ' Publish</button>'
            . '</div>';
    }

    protected function renderViewModeToggle(): string
    {
        return '<div class="flex rounded-lg border border-gray-200 dark:border-gray-700 p-0.5 bg-gray-100 dark:bg-gray-800 w-fit">'
            . '<button type="button" class="fi-btn fi-btn-size-sm px-3 py-2 text-sm rounded-md bg-white dark:bg-gray-700 shadow-sm font-medium text-gray-950 dark:text-white">Builder View</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-size-sm px-3 py-2 text-sm rounded-md text-gray-600 dark:text-gray-400 hover:text-gray-950 dark:hover:text-white">Preview Form</button>'
            . '</div>';
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    protected function getFieldLibrarySchema(): array
    {
        $fields = [
            'Short Text',
            'Paragraph',
            'Number',
            'Date',
            'Multiple Choice',
            'Dropdown',
            'Checkbox',
            'Toggle',
            'Section Title',
            'Note Text',
        ];

        return array_map(function (string $label): Section {
            return Section::make()
                ->schema([
                    Text::make($label)->size(TextSize::Small)->weight(FontWeight::Medium),
                ])
                ->contained()
                ->compact();
        }, $fields);
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    protected function getBuilderCanvasSchema(): array
    {
        return [
            Section::make()
                ->contained()
                ->schema([
                    Text::make('Patient Name')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                    Text::make('Short Text')->size(TextSize::ExtraSmall)->color('gray'),
                    Html::make(fn () => $this->renderFieldActions()),
                ]),
            Section::make()
                ->contained()
                ->schema([
                    Text::make('Pain Level')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                    Text::make('Multiple Choice')->size(TextSize::ExtraSmall)->color('gray'),
                    Text::make('Options: Mild, Moderate, Severe')->size(TextSize::ExtraSmall)->color('gray'),
                    Html::make(fn () => $this->renderFieldActions()),
                ]),
            Section::make()
                ->contained()
                ->schema([
                    Text::make('Mobility Rating')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                    Text::make('Dropdown')->size(TextSize::ExtraSmall)->color('gray'),
                    Html::make(fn () => $this->renderFieldActions()),
                ]),
        ];
    }

    protected function renderFieldActions(): string
    {
        return '<div class="flex flex-wrap items-center gap-2 pt-2 mt-2 border-t border-gray-200 dark:border-gray-700">'
            . '<button type="button" class="fi-btn fi-btn-outline fi-btn-color-primary fi-btn-size-sm px-2 py-1 text-xs rounded-lg">Edit</button>'
            . '<button type="button" class="fi-btn fi-btn-outline fi-btn-color-gray fi-btn-size-sm px-2 py-1 text-xs rounded-lg">Duplicate</button>'
            . '<button type="button" class="fi-btn fi-btn-outline fi-btn-color-gray fi-btn-size-sm px-2 py-1 text-xs rounded-lg">Delete</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-color-gray fi-btn-size-sm px-2 py-1 text-xs rounded-lg">Move</button>'
            . '</div>';
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    protected function getFieldSettingsSchema(): array
    {
        return [
            Text::make('Field Label')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            Text::make('Patient Name')->size(TextSize::Small)->color('gray'),
            Text::make('Placeholder Text')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            Text::make('Enter full name')->size(TextSize::Small)->color('gray'),
            Text::make('Required')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            Html::make(fn () => '<div class="flex items-center gap-2"><button type="button" class="fi-btn fi-btn-sm rounded-lg bg-primary-100 text-primary-600 dark:bg-primary-900/30 dark:text-primary-400 px-2 py-1 text-xs font-medium">On</button><span class="text-xs text-gray-500">Toggle</span></div>'),
            Text::make('Help Text')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            Text::make('Please enter the patient\'s full legal name.')->size(TextSize::Small)->color('gray'),
            Text::make('Field Width')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            Text::make('Full width')->size(TextSize::Small)->color('gray'),
            Section::make('Options (for Multiple Choice / Dropdown)')
                ->contained(false)
                ->schema([
                    Text::make('Mild, Moderate, Severe')->size(TextSize::ExtraSmall)->color('gray'),
                ])
                ->compact(),
        ];
    }
}
