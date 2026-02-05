<?php

namespace App\Filament\Admin\Pages;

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
    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-calendar-days';
    }

    protected static ?string $navigationLabel = 'Appointments';

    protected static ?int $navigationSort = 3;

    public function getTitle(): string
    {
        return 'Appointments';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('Clinic-wide calendar and scheduling.')->size(TextSize::Small)->color('gray'),
                    Grid::make(['default' => 1, 'sm' => 3])
                        ->schema([
                            Section::make()->contained()->icon('heroicon-o-calendar-days')->iconColor('primary')
                                ->schema([
                                    Text::make('5')->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Total Scheduled')->size(TextSize::Small)->color('gray'),
                                    Text::make('Upcoming appointments')->size(TextSize::ExtraSmall)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-check-circle')->iconColor('success')
                                ->schema([
                                    Text::make('0')->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Completed')->size(TextSize::Small)->color('gray'),
                                    Text::make('This week')->size(TextSize::ExtraSmall)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-x-circle')->iconColor('gray')
                                ->schema([
                                    Text::make('0')->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Missed')->size(TextSize::Small)->color('gray'),
                                    Text::make('This week')->size(TextSize::ExtraSmall)->color('gray'),
                                ]),
                        ]),
                    Html::make(fn () => $this->getAppointmentsListHtml()),
                ]),
        ]);
    }

    /** UI only – static mock data */
    protected function getAppointmentsListHtml(): string
    {
        $items = [
            ['time' => '09:00', 'duration' => '45m', 'patient' => 'John Anderson', 'therapist' => 'Dr. Michael Chen', 'type' => 'Follow Up', 'status' => 'scheduled'],
            ['time' => '10:30', 'duration' => '60m', 'patient' => 'Sarah Mitchell', 'therapist' => 'Dr. Emily Rodriguez', 'type' => 'Initial Assessment', 'status' => 'scheduled'],
            ['time' => '14:00', 'duration' => '45m', 'patient' => 'Lisa Park', 'therapist' => 'Dr. James Wilson', 'type' => 'Follow Up', 'status' => 'scheduled'],
        ];

        $cards = '';
        foreach ($items as $a) {
            $badgeClass = match ($a['status']) {
                'completed' => 'thera-badge-completed',
                'missed' => 'thera-badge-missed',
                default => 'thera-badge-scheduled',
            };
            $statusLabel = ucfirst($a['status']);
            $cards .= '<div class="thera-table-card p-4 flex flex-wrap items-center gap-4">';
            $cards .= '<div class="flex items-center gap-3 shrink-0 rounded-lg px-3 py-2 text-white font-semibold text-sm" style="background-color:#3E6AB3">' . e($a['time']) . ' <span class="opacity-90 font-normal">' . e($a['duration']) . '</span></div>';
            $cards .= '<div class="flex-1 min-w-0">';
            $cards .= '<div class="font-medium text-gray-900 dark:text-white">' . e($a['patient']) . '</div>';
            $cards .= '<div class="text-sm text-gray-500 dark:text-gray-400">' . e($a['therapist']) . ' · ' . e($a['type']) . '</div>';
            $cards .= '</div>';
            $cards .= '<span class="' . $badgeClass . '">' . $statusLabel . '</span>';
            $cards .= '<span class="thera-btn-outline mr-1">Edit</span><span class="thera-btn-outline">View</span>';
            $cards .= '</div>';
        }

        return '<div class="mt-4"><h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">Thursday, February 5, 2026</h3><div class="space-y-3">' . $cards . '</div></div>';
    }
}
