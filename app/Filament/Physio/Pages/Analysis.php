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

class Analysis extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Analysis';

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'analysis';

    public function getTitle(): string
    {
        return 'Analysis';
    }

    public function getSubheading(): ?string
    {
        return 'Insights and performance statistics for your physiotherapy practice.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // SECTION 1 — PAGE HEADER + TIME RANGE FILTER
            Section::make()
                ->schema([
                    Grid::make(['default' => 1, 'lg' => 2])
                        ->schema([
                            Grid::make(1)->schema([
                                Text::make('Analysis')
                                    ->size(TextSize::Large)
                                    ->weight(FontWeight::Bold),
                                Text::make('Insights and performance statistics for your physiotherapy practice.')
                                    ->size(TextSize::Small)
                                    ->color('gray'),
                            ]),
                            Html::make(fn () => $this->renderTimeRangeFilter()),
                        ])
                        ->columns(['default' => 1, 'lg' => 2]),
                ]),

            // SECTION 2 — KPI METRICS
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->schema([
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-user-group')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('128')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Total Patients')->size(TextSize::Small)->color('gray'),
                            Text::make('All time')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-clipboard-document-check')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('42')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Active Cases')->size(TextSize::Small)->color('gray'),
                            Text::make('In treatment')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-calendar-days')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('186')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Monthly Sessions')->size(TextSize::Small)->color('gray'),
                            Text::make('This month')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-currency-dollar')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('$4,200')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Revenue Snapshot')->size(TextSize::Small)->color('gray'),
                            Text::make('Current period')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                ]),

            // SECTION 3 — CHARTS
            Grid::make(['default' => 1, 'lg' => 2])
                ->schema([
                    Section::make('Patient Growth')
                        ->description('New patients over the last 7 days.')
                        ->contained()
                        ->schema([
                            Html::make(fn () => $this->renderChartPlaceholder('patient-growth')),
                        ]),
                    Section::make('Sessions Activity')
                        ->description('Sessions completed per day.')
                        ->contained()
                        ->schema([
                            Html::make(fn () => $this->renderChartPlaceholder('sessions-activity')),
                        ]),
                ]),

            // SECTION 4 — INSIGHTS
            Grid::make(['default' => 1, 'md' => 3])
                ->schema([
                    Section::make('Top Injury Types')
                        ->contained()
                        ->icon('heroicon-o-chart-pie')
                        ->iconColor('primary')
                        ->schema([
                            Grid::make(['default' => 2])->schema([
                                Text::make('Knee')->size(TextSize::Small),
                                Text::make('32%')->size(TextSize::Small)->badge()->color('primary'),
                            ]),
                            Grid::make(['default' => 2])->schema([
                                Text::make('Shoulder')->size(TextSize::Small)->color('gray'),
                                Text::make('24%')->size(TextSize::Small)->badge()->color('primary'),
                            ]),
                            Grid::make(['default' => 2])->schema([
                                Text::make('Back')->size(TextSize::Small)->color('gray'),
                                Text::make('18%')->size(TextSize::Small)->badge()->color('gray'),
                            ]),
                        ]),
                    Section::make('Follow-Up Required')
                        ->contained()
                        ->icon('heroicon-o-bell-alert')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('5 patients require follow-up this week.')
                                ->size(TextSize::Small)
                                ->color('gray'),
                        ]),
                    Section::make('Average Recovery')
                        ->contained()
                        ->icon('heroicon-o-arrow-trending-up')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('63%')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Average recovery progress')
                                ->size(TextSize::Small)
                                ->color('gray'),
                        ]),
                ]),
        ]);
    }

    protected function renderTimeRangeFilter(): string
    {
        return '<div class="flex flex-wrap items-center justify-end gap-2">'
            . '<select class="fi-select block rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2 px-3 min-w-[140px]" aria-label="Time range">'
            . '<option>Last 7 Days</option>'
            . '<option>Last 30 Days</option>'
            . '<option>Last 3 Months</option>'
            . '</select>'
            . '</div>';
    }

    protected function renderChartPlaceholder(string $id): string
    {
        return '<div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 flex items-center justify-center min-h-[220px]">'
            . '<span class="text-sm text-gray-500 dark:text-gray-400">Chart placeholder – ' . e($id) . '</span>'
            . '</div>';
    }
}
