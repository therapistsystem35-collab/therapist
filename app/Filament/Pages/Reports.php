<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Reports extends Page
{
    protected string $view = 'filament.pages.reports';

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-chart-bar';
    }

    protected static ?string $navigationLabel = 'Reports';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): ?string
    {
        return 'Analytics';
    }

    public function getTitle(): string
    {
        return 'Reports & Analytics';
    }

    public function getDummyReports(): array
    {
        return [
            'Overview' => [
                'Total Users' => 156,
                'Active Doctors' => 42,
                'Total Patients' => 1,234,
                'Active Sessions' => 89,
                'Monthly Revenue' => '$45,230',
            ],
            'Recent Activity' => [
                ['date' => '2024-01-15', 'action' => 'New patient registered', 'count' => 12],
                ['date' => '2024-01-14', 'action' => 'Documents uploaded', 'count' => 45],
                ['date' => '2024-01-14', 'action' => 'Appointments scheduled', 'count' => 67],
                ['date' => '2024-01-13', 'action' => 'Notes created', 'count' => 89],
            ],
            'Top Doctors' => [
                ['name' => 'Dr. Sarah Johnson', 'patients' => 145, 'sessions' => 234],
                ['name' => 'Dr. Michael Chen', 'patients' => 132, 'sessions' => 198],
                ['name' => 'Dr. Ahmed Al-Mansouri', 'patients' => 98, 'sessions' => 156],
            ],
            'Monthly Trends' => [
                'January 2024' => ['patients' => 1234, 'sessions' => 3456, 'revenue' => 45230],
                'December 2023' => ['patients' => 1189, 'sessions' => 3210, 'revenue' => 41200],
                'November 2023' => ['patients' => 1156, 'sessions' => 2987, 'revenue' => 38900],
            ],
        ];
    }
}
