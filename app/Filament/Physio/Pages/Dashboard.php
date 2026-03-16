<?php

namespace App\Filament\Physio\Pages;

use Filament\Panel;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class Dashboard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = -2;

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }

    public function getTitle(): string
    {
        return 'Dashboard';
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // SECTION 1 — PAGE HEADER
            Section::make()
                ->schema([
                    Grid::make(['default' => 1, 'lg' => 2])
                        ->schema([
                            Grid::make(1)->schema([
                                Text::make('Dashboard')
                                    ->size(TextSize::Large)
                                    ->weight(FontWeight::Bold),
                                Text::make('Your practice at a glance. Stay on top of today\'s schedule and key metrics.')
                                    ->size(TextSize::Small)
                                    ->color('gray'),
                            ]),
                            Html::make(fn () => $this->renderHeaderActions()),
                        ])
                        ->columns(['default' => 1, 'lg' => 2]),
                ]),

            // SECTION 2 — KPI STAT CARDS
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
                            Text::make('4 of 9')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make("Today's Sessions")->size(TextSize::Small)->color('gray'),
                            Text::make('Completed so far')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-chart-bar')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('186')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Monthly Sessions')->size(TextSize::Small)->color('gray'),
                            Text::make('+14 vs last month')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                ]),

            // SECTION 3 — MAIN DASHBOARD GRID (2/3 left, 1/3 right)
            Grid::make(['default' => 1, 'lg' => 3])
                ->schema([
                    Grid::make(1)->columnSpan(['default' => 1, 'lg' => 2])->schema([
                        Section::make('Upcoming Appointments')
                            ->contained()
                            ->schema($this->getUpcomingAppointmentsSchema()),
                        Section::make('Recent Patients')
                            ->contained()
                            ->schema($this->getRecentPatientsSchema()),
                    ]),
                    Grid::make(1)->columnSpan(['default' => 1, 'lg' => 1])->schema([
                        Section::make('Notifications')
                            ->contained()
                            ->schema($this->getNotificationsSchema()),
                        Section::make('Quick Insights')
                            ->contained()
                            ->schema($this->getQuickInsightsSchema()),
                    ]),
                ]),

            // SECTION 4 — ANALYTICS
            Grid::make(['default' => 1, 'lg' => 2])
                ->schema([
                    Section::make('Patient Activity Trend')
                        ->description('New and returning patients over the last 7 days.')
                        ->contained()
                        ->schema([
                            Html::make(fn () => $this->renderChartPlaceholder('patient-activity')),
                        ]),
                    Section::make('Weekly Sessions Overview')
                        ->description('Sessions completed by day this week.')
                        ->contained()
                        ->schema([
                            Html::make(fn () => $this->renderChartPlaceholder('weekly-sessions')),
                        ]),
                ]),
        ]);
    }

    protected function renderHeaderActions(): string
    {
        $svg = fn (string $path) => '<svg class="fi-btn-icon shrink-0" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="' . $path . '"/></svg>';
        $userPlus = 'M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.766z';
        $calendar = 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5';
        $document = 'M8.25 7.5V6.108c0-1.135.845-2.098 1.976-2.192a48.424 48.424 0 011.123-.08m5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z';

        return '<div class="flex flex-wrap items-center justify-end gap-2">'
            . '<button type="button" class="fi-btn relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus:ring-2 fi-btn-color-primary fi-btn-size-sm fi-btn-outline fi-btn-icon-position-start gap-1.5 px-3 py-2 text-sm inline-grid shadow-sm bg-transparent rounded-lg">' . $svg($userPlus) . ' Add Patient</button>'
            . '<button type="button" class="fi-btn relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus:ring-2 fi-btn-color-primary fi-btn-size-sm fi-btn-outline fi-btn-icon-position-start gap-1.5 px-3 py-2 text-sm inline-grid shadow-sm bg-transparent rounded-lg">' . $svg($calendar) . ' New Appointment</button>'
            . '<button type="button" class="fi-btn relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus:ring-2 fi-btn-color-primary fi-btn-size-sm fi-btn-outline fi-btn-icon-position-start gap-1.5 px-3 py-2 text-sm inline-grid shadow-sm bg-transparent rounded-lg">' . $svg($document) . ' Create Template</button>'
            . '</div>';
    }

    /** @return array<int, \Filament\Schemas\Components\Grid> */
    protected function getUpcomingAppointmentsSchema(): array
    {
        $header = Grid::make(['default' => 2, 'md' => 4])
            ->schema([
                Text::make('Patient')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Time')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Session Type')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Status')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            ]);

        $rows = [
            ['patient' => 'Robert Lee', 'time' => '11:30 – 12:15', 'session' => 'Exercise progression', 'status' => 'In Progress', 'color' => 'success'],
            ['patient' => 'Alex Garcia', 'time' => '14:00 – 14:45', 'session' => 'Follow-up', 'status' => 'Scheduled', 'color' => 'primary'],
        ];

        $rowSchemas = array_map(fn (array $r): Grid => Grid::make(['default' => 2, 'md' => 4])
            ->schema([
                Text::make($r['patient'])->size(TextSize::Small),
                Text::make($r['time'])->size(TextSize::Small)->color('gray'),
                Text::make($r['session'])->size(TextSize::Small)->color('gray'),
                Text::make($r['status'])->size(TextSize::Small)->badge()->color($r['color']),
            ]), $rows);

        return array_merge([$header], $rowSchemas);
    }

    /** @return array<int, \Filament\Schemas\Components\Grid> */
    protected function getRecentPatientsSchema(): array
    {
        $header = Grid::make(['default' => 2, 'md' => 4])
            ->schema([
                Text::make('Patient')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Injury')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Last Session')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make('Status')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            ]);

        $rows = [
            ['patient' => 'Alex Garcia', 'injury' => 'Ankle sprain', 'last' => '2 days ago', 'status' => 'Active', 'color' => 'success'],
            ['patient' => 'Clara Nguyen', 'injury' => 'Post-op knee rehab', 'last' => 'Yesterday', 'status' => 'Active', 'color' => 'success'],
            ['patient' => 'Tom Müller', 'injury' => 'Rotator cuff tendinopathy', 'last' => '5 days ago', 'status' => 'In progress', 'color' => 'primary'],
        ];

        $rowSchemas = array_map(fn (array $r): Grid => Grid::make(['default' => 2, 'md' => 4])
            ->schema([
                Text::make($r['patient'])->size(TextSize::Small),
                Text::make($r['injury'])->size(TextSize::Small)->color('gray'),
                Text::make($r['last'])->size(TextSize::Small)->color('gray'),
                Text::make($r['status'])->size(TextSize::Small)->badge()->color($r['color']),
            ]), $rows);

        return array_merge([$header], $rowSchemas);
    }

    /** @return array<int, \Filament\Schemas\Components\Grid> */
    protected function getNotificationsSchema(): array
    {
        $items = [
            ['icon' => 'heroicon-o-document-check', 'title' => 'New patient intake completed', 'desc' => 'Sarah Johnson submitted her pre-assessment questionnaire.', 'time' => '15 min ago', 'badge' => 'success'],
            ['icon' => 'heroicon-o-clipboard-document-list', 'title' => 'Exercise program review due', 'desc' => 'Check James Parker\'s home program before tomorrow\'s follow-up.', 'time' => '2 hours ago', 'badge' => 'warning'],
            ['icon' => 'heroicon-o-calendar-days', 'title' => 'Appointment rescheduled', 'desc' => 'Mark Evans moved his session from 14:00 to 16:00 today.', 'time' => '4 hours ago', 'badge' => 'gray'],
        ];

        return array_map(function (array $n): Grid {
            return Grid::make(1)->schema([
                Section::make()
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 2])->schema([
                            Grid::make(1)->schema([
                                Text::make($n['title'])->size(TextSize::Small)->weight(FontWeight::SemiBold),
                                Text::make($n['desc'])->size(TextSize::Small)->color('gray'),
                            ]),
                            Text::make($n['time'])->size(TextSize::ExtraSmall)->color('gray')->badge()->color($n['badge']),
                        ]),
                    ])
                    ->icon($n['icon'])
                    ->iconColor('gray')
                    ->contained(false),
            ]);
        }, $items);
    }

    /** @return array<int, \Filament\Schemas\Components\Text> */
    protected function getQuickInsightsSchema(): array
    {
        return [
            Text::make('Most common injury this week')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            Text::make('Knee injuries (32%)')->size(TextSize::Small)->color('gray'),
            Text::make('Patients needing follow-up')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            Text::make('5 patients require review')->size(TextSize::Small)->color('gray'),
            Text::make('Sessions completed today')->size(TextSize::Small)->weight(FontWeight::SemiBold),
            Text::make('4 of 9 sessions completed')->size(TextSize::Small)->color('gray'),
        ];
    }

    protected function renderChartPlaceholder(string $id): string
    {
        $height = '200';
        return '<div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 flex items-center justify-center" style="min-height:' . $height . 'px">'
            . '<span class="text-sm text-gray-500 dark:text-gray-400">Chart placeholder – ' . $id . '</span>'
            . '</div>';
    }
}
