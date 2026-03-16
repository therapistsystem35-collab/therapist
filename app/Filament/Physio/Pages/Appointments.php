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

class Appointments extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Appointments';

    protected static ?int $navigationSort = 2;

    public function getTitle(): string
    {
        return 'Appointments';
    }

    public function getSubheading(): ?string
    {
        return 'Manage your schedule and upcoming patient sessions.';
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
                                Text::make('Appointments')
                                    ->size(TextSize::Large)
                                    ->weight(FontWeight::Bold),
                                Text::make('Manage your schedule and upcoming patient sessions.')
                                    ->size(TextSize::Small)
                                    ->color('gray'),
                            ]),
                            Html::make(fn () => $this->renderHeaderActions()),
                        ])
                        ->columns(['default' => 1, 'lg' => 2]),
                ]),

            // SECTION 2 + 3 + 4 — CALENDAR CONTROLS, MAIN CALENDAR, SIDE PANEL
            Grid::make(['default' => 1, 'lg' => 3])
                ->schema([
                    // Main area: controls + calendar
                    Grid::make(1)->columnSpan(['default' => 1, 'lg' => 2])->schema([
                        Section::make()
                            ->contained()
                            ->schema([
                                Html::make(fn () => $this->renderCalendarControls()),
                            ]),
                        Section::make('Today – March 16, 2026')
                            ->contained()
                            ->description('Your appointment blocks for today.')
                            ->schema([
                                Html::make(fn () => $this->renderCalendarBlocks()),
                            ]),
                    ]),
                    // Side panel
                    Grid::make(1)->columnSpan(['default' => 1, 'lg' => 1])->schema([
                        Section::make('Upcoming Appointments')
                            ->contained()
                            ->schema($this->getUpcomingAppointmentsSchema()),
                        Section::make('Today Summary')
                            ->contained()
                            ->schema($this->getTodaySummarySchema()),
                        Section::make('Available Slots')
                            ->contained()
                            ->schema($this->getAvailableSlotsSchema()),
                    ]),
                ]),
        ]);
    }

    protected function renderHeaderActions(): string
    {
        $svg = fn (string $path) => '<svg class="fi-btn-icon shrink-0" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="' . $path . '"/></svg>';
        $plus = 'M12 4.5v15m7.5-7.5h-15';
        $block = 'M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372v8.367z';

        return '<div class="flex flex-wrap items-center justify-end gap-2">'
            . '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm fi-btn-outline gap-1.5 px-3 py-2 text-sm inline-flex items-center font-semibold rounded-lg">' . $svg($plus) . ' Create Appointment</button>'
            . '<button type="button" class="fi-btn fi-btn-color-gray fi-btn-size-sm fi-btn-outline gap-1.5 px-3 py-2 text-sm inline-flex items-center font-semibold rounded-lg">' . $svg($block) . ' Block Time</button>'
            . '</div>';
    }

    protected function renderCalendarControls(): string
    {
        $searchPath = 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z';
        $searchSvg = '<svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 shrink-0 text-gray-400" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' . $searchPath . '"/></svg>';

        $inputClass = 'fi-input block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2';
        $selectClass = 'fi-select block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2 px-3';

        return '<div class="flex flex-col gap-4 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">'
            . '<div class="flex items-center gap-2">'
            . '<button type="button" class="fi-btn fi-btn-color-primary fi-btn-size-sm px-3 py-2 text-sm rounded-lg font-medium bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-400">Today</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-color-gray fi-btn-size-sm px-3 py-2 text-sm rounded-lg">Week</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-color-gray fi-btn-size-sm px-3 py-2 text-sm rounded-lg">Month</button>'
            . '</div>'
            . '<div class="relative flex-1 min-w-0 sm:max-w-xs">'
            . $searchSvg
            . '<input type="text" placeholder="Search patient" class="' . $inputClass . ' pl-10 pr-3" readonly>'
            . '</div>'
            . '<select class="' . $selectClass . '" aria-label="Session type"><option value="">Session type</option><option>Initial Assessment</option><option>Follow-up</option><option>Exercise progression</option><option>Evaluation</option></select>'
            . '</div>';
    }

    protected function renderCalendarBlocks(): string
    {
        $appointments = [
            ['patient' => 'Robert Lee', 'time' => '11:30 – 12:15', 'type' => 'Exercise progression', 'status' => 'In Progress', 'badge' => 'success'],
            ['patient' => 'Alex Garcia', 'time' => '14:00 – 14:45', 'type' => 'Follow-up', 'status' => 'Scheduled', 'badge' => 'primary'],
        ];

        $html = '<div class="grid gap-4 sm:grid-cols-2">';
        foreach ($appointments as $a) {
            $badgeClass = $a['badge'] === 'success' ? 'fi-badge-success' : 'fi-badge-primary';
            $html .= '<div class="fi-section rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800/50">'
                . '<div class="font-medium text-gray-950 dark:text-white">' . e($a['patient']) . '</div>'
                . '<div class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">' . e($a['time']) . '</div>'
                . '<div class="text-sm text-gray-600 dark:text-gray-300 mt-1">' . e($a['type']) . '</div>'
                . '<span class="fi-badge fi-badge-sm ' . $badgeClass . ' inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium mt-2">' . e($a['status']) . '</span>'
                . '</div>';
        }
        $html .= '</div>';

        return $html;
    }

    /** @return array<int, \Filament\Schemas\Components\Text> */
    protected function getUpcomingAppointmentsSchema(): array
    {
        return [
            Text::make('Robert Lee')->size(TextSize::Small)->weight(FontWeight::Medium),
            Text::make('11:30 – 12:15')->size(TextSize::Small)->color('gray'),
            Text::make('Alex Garcia')->size(TextSize::Small)->weight(FontWeight::Medium),
            Text::make('14:00 – 14:45')->size(TextSize::Small)->color('gray'),
        ];
    }

    /** @return array<int, \Filament\Schemas\Components\Grid> */
    protected function getTodaySummarySchema(): array
    {
        $stats = [
            ['label' => 'Total Sessions Today', 'value' => '9'],
            ['label' => 'Completed Sessions', 'value' => '4'],
            ['label' => 'Remaining Sessions', 'value' => '5'],
        ];

        return array_map(fn (array $s): Grid => Grid::make(['default' => 2])
            ->schema([
                Text::make($s['label'])->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make($s['value'])->size(TextSize::Small)->weight(FontWeight::Bold)->color('gray'),
            ]), $stats);
    }

    /** @return array<int, \Filament\Schemas\Components\Text> */
    protected function getAvailableSlotsSchema(): array
    {
        return [
            Text::make('10:00 – Free')->size(TextSize::Small)->color('gray'),
            Text::make('12:30 – Free')->size(TextSize::Small)->color('gray'),
            Text::make('16:00 – Free')->size(TextSize::Small)->color('gray'),
        ];
    }
}
