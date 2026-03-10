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
        return 'Appointments';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Html::make(fn () => $this->getAppointmentsHtml()),
                ]),
        ]);
    }

    protected function getAppointmentsHtml(): string
    {
        $calSvg = '<svg style="width:16px;height:16px" class="shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>';
        $clockSvg = '<svg style="width:14px;height:14px" class="shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
        $plusSvg = '<svg style="width:16px;height:16px" class="shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>';

        $dates = [
            ['date' => 'Thursday, February 5, 2026', 'items' => [
                ['time' => '09:00', 'duration' => '45m', 'patient' => 'John Anderson', 'condition' => 'Lower back pain', 'status' => 'scheduled'],
                ['time' => '10:30', 'duration' => '60m', 'patient' => 'Sarah Mitchell', 'condition' => 'Follow Up', 'status' => 'scheduled'],
            ]],
        ];

        $html = '<div class="space-y-6">';
        $html .= '<div class="mb-6">';
        $html .= '<h2 class="text-xl font-semibold text-gray-950 dark:text-white">Appointment Scheduling</h2>';
        $html .= '<p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Manage your appointment calendar</p>';
        $html .= '</div>';
        $html .= '<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">';
        $html .= '<div class="physio-view-toggle">';
        $html .= '<button type="button" class="physio-view-active">Day View</button>';
        $html .= '<button type="button">Week View</button>';
        $html .= '</div>';
        $html .= '<button type="button" class="physio-btn-primary">' . $plusSvg . ' Create Appointment</button>';
        $html .= '</div>';

        $html .= '<div class="grid gap-4 sm:grid-cols-4">';
        $html .= '<div class="physio-stat-card"><p class="text-2xl font-bold" style="color:#0f172a">4</p><p class="text-sm font-medium" style="color:#475569">Scheduled</p></div>';
        $html .= '<div class="physio-stat-card"><p class="text-2xl font-bold" style="color:#0f172a">0</p><p class="text-sm font-medium" style="color:#475569">Completed</p></div>';
        $html .= '<div class="physio-stat-card"><p class="text-2xl font-bold" style="color:#0f172a">0</p><p class="text-sm font-medium" style="color:#475569">Missed</p></div>';
        $html .= '<div class="physio-stat-card"><p class="text-2xl font-bold" style="color:#0f172a">0</p><p class="text-sm font-medium" style="color:#475569">Cancelled</p></div>';
        $html .= '</div>';

        foreach ($dates as $group) {
            $html .= '<div class="physio-card" style="overflow:hidden;background:#fff;border-radius:1rem;box-shadow:0 1px 3px 0 rgb(0 0 0/0.08)">';
            $html .= '<div style="padding:0.75rem 1.5rem;background:#f8fafc;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;gap:0.5rem">';
            $html .= '<span style="color:#207Fbf;display:flex">' . $calSvg . '</span>';
            $html .= '<h3 style="font-size:0.875rem;font-weight:600;color:#334155">' . e($group['date']) . '</h3>';
            $html .= '</div>';
            $html .= '<div>';

            foreach ($group['items'] as $a) {
                $badgeClass = match ($a['status']) {
                    'completed' => 'physio-badge-completed',
                    'missed' => 'physio-badge-missed',
                    'cancelled' => 'physio-badge-cancelled',
                    default => 'physio-badge-scheduled',
                };
                $html .= '<div class="physio-appt-row">';
                $html .= '<div class="physio-time-block">' . $clockSvg . ' ' . e($a['time']) . ' ' . e($a['duration']) . '</div>';
                $html .= '<div style="flex:1;min-width:0">';
                $html .= '<div style="font-weight:500;color:#0f172a">' . e($a['patient']) . '</div>';
                $html .= '<div style="font-size:0.875rem;color:#64748b">' . e($a['condition']) . '</div>';
                $html .= '</div>';
                $html .= '<span class="' . $badgeClass . '">' . ucfirst($a['status']) . '</span>';
                $html .= '<button type="button" class="physio-btn-secondary">Edit</button>';
                $html .= '</div>';
            }
            $html .= '</div></div>';
        }

        $html .= '</div>';

        return $html;
    }
}
