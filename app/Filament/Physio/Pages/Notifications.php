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

class Notifications extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?string $navigationLabel = 'Notifications';

    protected static ?int $navigationSort = 5;

    public function getTitle(): string
    {
        return 'Notifications';
    }

    public function getSubheading(): ?string
    {
        return 'Stay updated with patient activity, reminders, and system alerts.';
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
                                Text::make('Notifications')
                                    ->size(TextSize::Large)
                                    ->weight(FontWeight::Bold),
                                Text::make('Stay updated with patient activity, reminders, and system alerts.')
                                    ->size(TextSize::Small)
                                    ->color('gray'),
                            ]),
                            Html::make(fn () => $this->renderHeaderActions()),
                        ])
                        ->columns(['default' => 1, 'lg' => 2]),
                ]),

            // SECTION 2 — NOTIFICATION SUMMARY
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->schema([
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-bell')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('32')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Total Notifications')->size(TextSize::Small)->color('gray'),
                            Text::make('All time')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-envelope')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('6')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Unread Notifications')->size(TextSize::Small)->color('gray'),
                            Text::make('Need attention')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-clock')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('3')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Reminders')->size(TextSize::Small)->color('gray'),
                            Text::make('Upcoming tasks')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-exclamation-triangle')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('2')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('System Alerts')->size(TextSize::Small)->color('gray'),
                            Text::make('System updates')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                ]),

            // SECTION 3 — FILTERS
            Section::make()
                ->contained()
                ->schema([
                    Html::make(fn () => $this->renderFilters()),
                ]),

            // SECTION 4 — NOTIFICATIONS LIST
            Section::make('Notifications')
                ->contained()
                ->schema([
                    Html::make(fn () => $this->renderNotificationsList()),
                ]),
        ]);
    }

    protected function renderHeaderActions(): string
    {
        return '<div class="flex flex-wrap items-center justify-end gap-2">'
            . '<button type="button" class="fi-btn fi-btn-outline fi-btn-color-gray fi-btn-size-sm px-3 py-2 text-sm rounded-lg font-medium">Mark All as Read</button>'
            . '<button type="button" class="fi-btn fi-btn-outline fi-btn-color-primary fi-btn-size-sm px-3 py-2 text-sm rounded-lg font-medium">Notification Settings</button>'
            . '</div>';
    }

    protected function renderFilters(): string
    {
        $searchPath = 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z';
        $searchSvg = '<svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 shrink-0 text-gray-400" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' . $searchPath . '"/></svg>';

        $inputClass = 'fi-input block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2 pl-10 pr-3';
        $selectClass = 'fi-select block w-full rounded-lg border-gray-300 shadow-sm text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-white py-2 px-3';

        $tabs = '<div class="flex flex-wrap gap-1 rounded-lg border border-gray-200 dark:border-gray-700 p-0.5 bg-gray-50 dark:bg-gray-800/50">'
            . '<button type="button" class="fi-btn fi-btn-size-sm px-3 py-2 text-sm rounded-md bg-white dark:bg-gray-700 shadow-sm font-medium text-gray-950 dark:text-white">All</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-size-sm px-3 py-2 text-sm rounded-md text-gray-600 dark:text-gray-400">Unread</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-size-sm px-3 py-2 text-sm rounded-md text-gray-600 dark:text-gray-400">Patient</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-size-sm px-3 py-2 text-sm rounded-md text-gray-600 dark:text-gray-400">System</button>'
            . '<button type="button" class="fi-btn fi-btn-ghost fi-btn-size-sm px-3 py-2 text-sm rounded-md text-gray-600 dark:text-gray-400">Reminders</button>'
            . '</div>';

        return '<div class="flex flex-col gap-4">'
            . $tabs
            . '<div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-3">'
            . '<div class="relative flex-1 min-w-0 sm:max-w-xs">' . $searchSvg . '<input type="text" placeholder="Search notifications" class="' . $inputClass . '" readonly></div>'
            . '<select class="' . $selectClass . ' w-full sm:w-auto min-w-[120px]" aria-label="Sort"><option value="">Sort by</option><option>Newest first</option><option>Oldest first</option><option>Type</option></select>'
            . '</div>'
            . '</div>';
    }

    protected function renderNotificationsList(): string
    {
        $svg = fn (string $path) => '<svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="' . $path . '"/></svg>';
        $icons = [
            'document' => 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m6.75 12l-3-3m0 0l-3 3m3-3v6m-1.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z',
            'clipboard' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z',
            'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
        ];

        $items = [
            ['icon' => $icons['document'], 'title' => 'New patient intake completed', 'message' => 'Sarah Johnson submitted her assessment form.', 'time' => '15 minutes ago', 'badge' => 'Patient', 'badge_color' => 'success'],
            ['icon' => $icons['clipboard'], 'title' => 'Exercise program review due', 'message' => 'Check James Parker\'s home program before tomorrow\'s session.', 'time' => '2 hours ago', 'badge' => 'Reminder', 'badge_color' => 'primary'],
            ['icon' => $icons['calendar'], 'title' => 'Appointment rescheduled', 'message' => 'Mark Evans moved his appointment from 14:00 to 16:00 today.', 'time' => '4 hours ago', 'badge' => 'System', 'badge_color' => 'gray'],
        ];

        $html = '<div class="space-y-3">';
        foreach ($items as $n) {
            $html .= '<div class="fi-section rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800/50 flex flex-col sm:flex-row sm:items-start gap-3">'
                . '<div class="flex items-start gap-3 min-w-0 flex-1">'
                . '<div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary-100 text-primary-600 dark:bg-primary-900/30 dark:text-primary-400">'
                . $svg($n['icon'])
                . '</div>'
                . '<div class="min-w-0 flex-1">'
                . '<div class="font-medium text-gray-950 dark:text-white">' . e($n['title']) . '</div>'
                . '<p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">' . e($n['message']) . '</p>'
                . '<p class="text-xs text-gray-400 dark:text-gray-500 mt-1">' . e($n['time']) . '</p>'
                . '</div>'
                . '</div>'
                . '<span class="fi-badge fi-badge-' . $n['badge_color'] . ' fi-badge-sm shrink-0 inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium">' . e($n['badge']) . '</span>'
                . '</div>';
        }
        $html .= '</div>';

        return $html;
    }
}
