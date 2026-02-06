<?php

namespace App\Filament\Physio\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class Appointments extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Appointments';

    protected static ?int $navigationSort = 2;

    public function getTitle(): string
    {
        return 'Appointment Scheduling';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Html::make(fn () => $this->getToggleAndStatsHtml()),
                    Html::make(fn () => $this->getAppointmentsListHtml()),
                ]),
        ]);
    }

    protected function getToggleAndStatsHtml(): string
    {
        return <<<'HTML'
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div class="inline-flex rounded-lg border border-gray-200 bg-gray-100 p-1 dark:border-gray-700 dark:bg-gray-800">
                <button type="button" class="rounded-md bg-white px-4 py-2 text-sm font-medium text-gray-900 shadow-sm dark:bg-gray-700 dark:text-white">Day View</button>
                <button type="button" class="rounded-md px-4 py-2 text-sm font-medium text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white">Week View</button>
            </div>
        </div>
        <div class="mb-6 grid gap-4 sm:grid-cols-4">
            <div class="physio-stat-card">
                <p class="text-2xl font-bold text-gray-950 dark:text-white">12</p>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Scheduled</p>
            </div>
            <div class="physio-stat-card">
                <p class="text-2xl font-bold text-gray-950 dark:text-white">8</p>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Completed</p>
            </div>
            <div class="physio-stat-card">
                <p class="text-2xl font-bold text-gray-950 dark:text-white">1</p>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Missed</p>
            </div>
            <div class="physio-stat-card">
                <p class="text-2xl font-bold text-gray-950 dark:text-white">2</p>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Cancelled</p>
            </div>
        </div>
        HTML;
    }

    protected function getAppointmentsListHtml(): string
    {
        $dates = [
            ['date' => 'Feb 7, 2026', 'items' => [
                ['time' => '09:00', 'patient' => 'John Anderson', 'condition' => 'Lower back pain', 'status' => 'scheduled'],
                ['time' => '10:30', 'patient' => 'Sarah Miller', 'condition' => 'Knee rehabilitation', 'status' => 'scheduled'],
                ['time' => '14:00', 'patient' => 'Robert Wilson', 'condition' => 'Shoulder injury', 'status' => 'scheduled'],
            ]],
            ['date' => 'Feb 8, 2026', 'items' => [
                ['time' => '09:00', 'patient' => 'Lisa Park', 'condition' => 'Neck pain', 'status' => 'scheduled'],
                ['time' => '11:00', 'patient' => 'John Anderson', 'condition' => 'Lower back pain', 'status' => 'scheduled'],
            ]],
        ];

        $html = '';
        foreach ($dates as $group) {
            $html .= '<h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">' . e($group['date']) . '</h3>';
            $html .= '<div class="space-y-3 mb-6">';
            foreach ($group['items'] as $a) {
                $badgeClass = match ($a['status']) {
                    'completed' => 'physio-badge-completed',
                    'missed' => 'physio-badge-missed',
                    'cancelled' => 'physio-badge-cancelled',
                    default => 'physio-badge-scheduled',
                };
                $html .= '<div class="physio-card p-4 flex flex-wrap items-center gap-4">';
                $html .= '<div class="flex items-center gap-3 shrink-0 rounded-lg px-3 py-2 text-white font-semibold text-sm" style="background-color:#207Fbf">' . e($a['time']) . '</div>';
                $html .= '<div class="flex-1 min-w-0">';
                $html .= '<div class="font-medium text-gray-900 dark:text-white">' . e($a['patient']) . '</div>';
                $html .= '<div class="text-sm text-gray-500 dark:text-gray-400">' . e($a['condition']) . '</div>';
                $html .= '</div>';
                $html .= '<span class="' . $badgeClass . '">' . ucfirst($a['status']) . '</span>';
                $html .= '<button type="button" class="physio-btn-outline">Edit</button>';
                $html .= '</div>';
            }
            $html .= '</div>';
        }

        return $html;
    }
}
