<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class UsersManagement extends Page
{
    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-users';
    }

    protected static ?string $navigationLabel = 'Users Management';

    protected static ?int $navigationSort = 1;

    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationGroup(): ?string
    {
        return 'System';
    }

    public function getTitle(): string
    {
        return 'Users Management';
    }

    public function content(Schema $schema): Schema
    {
        $users = $this->getDummyUsers();
        $total = count($users);
        $active = collect($users)->where('status', 'Active')->count();
        $patientsSum = collect($users)->sum('patients_count');

        $tableRows = array_merge(
            [
                Grid::make(['default' => 2, 'md' => 7])
                    ->schema([
                        Text::make('Name')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Email')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Role')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Type')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Status')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Last Login')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Patients')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                    ]),
            ],
            array_map(fn (array $u): Grid => Grid::make(['default' => 2, 'md' => 7])
                ->schema([
                    Text::make($u['name'])->size(TextSize::Small),
                    Text::make($u['email'])->size(TextSize::Small)->color('gray'),
                    Text::make(ucfirst($u['role']))->size(TextSize::Small)->color('gray'),
                    Text::make($u['type'] ? ucfirst($u['type']) : '—')->size(TextSize::Small)->color('gray'),
                    Text::make($u['status'])->size(TextSize::Small)->badge()->color($u['status'] === 'Active' ? 'success' : 'gray'),
                    Text::make($u['last_login'])->size(TextSize::Small)->color('gray'),
                    Text::make((string) $u['patients_count'])->size(TextSize::Small)->color('gray'),
                ]), $users)
        );

        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('Manage system users, roles, and access.')->size(TextSize::Small)->color('gray'),
                    Grid::make(['default' => 1, 'sm' => 3])
                        ->schema([
                            Section::make()->contained()->icon('heroicon-o-users')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $total)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Total Users')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-user-check')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $active)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Active Users')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-user-group')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $patientsSum)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Total Patients')->size(TextSize::Small)->color('gray'),
                                ]),
                        ]),
                    Section::make('Users')
                        ->contained()
                        ->schema($tableRows),
                ]),
        ]);
    }

    /** @return array<int, array{id: int, name: string, email: string, role: string, type: string|null, status: string, last_login: string, patients_count: int}> */
    protected function getDummyUsers(): array
    {
        return [
            ['id' => 1, 'name' => 'Dr. Sarah Johnson', 'email' => 'sarah.johnson@example.com', 'role' => 'therapist', 'type' => 'physio', 'status' => 'Active', 'last_login' => '2024-01-15 14:30', 'patients_count' => 45],
            ['id' => 2, 'name' => 'Dr. Michael Chen', 'email' => 'michael.chen@example.com', 'role' => 'therapist', 'type' => 'physio', 'status' => 'Active', 'last_login' => '2024-01-15 12:15', 'patients_count' => 32],
            ['id' => 3, 'name' => 'Emily Rodriguez', 'email' => 'emily.rodriguez@example.com', 'role' => 'therapist', 'type' => 'physio', 'status' => 'Active', 'last_login' => '2024-01-15 10:45', 'patients_count' => 0],
            ['id' => 4, 'name' => 'Dr. Ahmed Al-Mansouri', 'email' => 'ahmed.almansouri@example.com', 'role' => 'therapist', 'type' => 'physio', 'status' => 'Inactive', 'last_login' => '2024-01-10 09:20', 'patients_count' => 18],
            ['id' => 5, 'name' => 'Admin User', 'email' => 'admin@therapist-system.com', 'role' => 'admin', 'type' => null, 'status' => 'Active', 'last_login' => '2024-01-15 16:00', 'patients_count' => 0],
        ];
    }
}
