<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class Reports extends Page
{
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

    public function content(Schema $schema): Schema
    {
        $data = $this->getDummyReports();
        $activity = $data['Recent Activity'] ?? [];
        $therapists = $data['Top Therapists'] ?? [];
        $overview = $data['Overview'] ?? [];

        $activityRows = array_map(fn (array $a): Section => Section::make()
            ->contained(false)
            ->schema([
                Text::make($a['action'])->size(TextSize::Small)->weight(FontWeight::SemiBold),
                Text::make($a['date'] . ' — ' . $a['count'] . ' items')->size(TextSize::Small)->color('gray'),
            ]), $activity);

        $therapistsTableRows = array_merge(
            [
                Grid::make(3)
                    ->schema([
                        Text::make('Therapist Name')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Patients')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Sessions')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                    ]),
            ],
            array_map(fn (array $d): Grid => Grid::make(3)
                ->schema([
                    Text::make($d['name'])->size(TextSize::Small),
                    Text::make((string) $d['patients'])->size(TextSize::Small)->color('gray'),
                    Text::make((string) $d['sessions'])->size(TextSize::Small)->color('gray'),
                ]), $therapists)
        );

        $totalUsers = $overview['Total Users'] ?? 0;
        $activeTherapists = $overview['Active Therapists'] ?? 0;
        $totalPatients = $overview['Total Patients'] ?? 0;
        $monthlyRevenue = $overview['Monthly Revenue'] ?? '$0';

        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('Clinic performance and insights.')->size(TextSize::Small)->color('gray'),
                    Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])
                        ->schema([
                            Section::make()->contained()->icon('heroicon-o-users')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $totalUsers)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Total Users')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-user-plus')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $activeTherapists)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Active Therapists')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-user-group')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $totalPatients)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Total Patients')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-currency-dollar')->iconColor('primary')
                                ->schema([
                                    Text::make($monthlyRevenue)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Monthly Revenue')->size(TextSize::Small)->color('gray'),
                                ]),
                        ]),
                    Section::make('Recent Activity')
                        ->contained()
                        ->schema($activityRows),
                    Section::make('Top Performing Therapists')
                        ->contained()
                        ->schema($therapistsTableRows),
                ]),
        ]);
    }

    /** @return array{Overview: array<string, int|string>, Recent Activity: array<int, array{date: string, action: string, count: int}>, Top Therapists: array<int, array{name: string, patients: int, sessions: int}>} */
    protected function getDummyReports(): array
    {
        return [
            'Overview' => [
                'Total Users' => 156,
                'Active Therapists' => 42,
                'Total Patients' => 1234,
                'Monthly Revenue' => '$45,230',
            ],
            'Recent Activity' => [
                ['date' => '2024-01-15', 'action' => 'New patient registered', 'count' => 12],
                ['date' => '2024-01-14', 'action' => 'Documents uploaded', 'count' => 45],
                ['date' => '2024-01-14', 'action' => 'Appointments scheduled', 'count' => 67],
                ['date' => '2024-01-13', 'action' => 'Notes created', 'count' => 89],
            ],
            'Top Therapists' => [
                ['name' => 'Dr. Sarah Johnson', 'patients' => 145, 'sessions' => 234],
                ['name' => 'Dr. Michael Chen', 'patients' => 132, 'sessions' => 198],
                ['name' => 'Dr. Ahmed Al-Mansouri', 'patients' => 98, 'sessions' => 156],
            ],
        ];
    }
}
