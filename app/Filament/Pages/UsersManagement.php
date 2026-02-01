<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class UsersManagement extends Page
{
    protected string $view = 'filament.pages.users-management';

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-users';
    }

    protected static ?string $navigationLabel = 'Users Management';

    protected static ?int $navigationSort = 1;

    public static function getNavigationGroup(): ?string
    {
        return 'System';
    }

    public function getTitle(): string
    {
        return 'Users Management';
    }

    public function getDummyUsers(): array
    {
        return [
            [
                'id' => 1,
                'name' => 'Dr. Sarah Johnson',
                'email' => 'sarah.johnson@example.com',
                'role' => 'Doctor',
                'status' => 'Active',
                'last_login' => '2024-01-15 14:30:00',
                'patients_count' => 45,
            ],
            [
                'id' => 2,
                'name' => 'Dr. Michael Chen',
                'email' => 'michael.chen@example.com',
                'role' => 'Doctor',
                'status' => 'Active',
                'last_login' => '2024-01-15 12:15:00',
                'patients_count' => 32,
            ],
            [
                'id' => 3,
                'name' => 'Emily Rodriguez',
                'email' => 'emily.rodriguez@example.com',
                'role' => 'Receptionist',
                'status' => 'Active',
                'last_login' => '2024-01-15 10:45:00',
                'patients_count' => 0,
            ],
            [
                'id' => 4,
                'name' => 'Dr. Ahmed Al-Mansouri',
                'email' => 'ahmed.almansouri@example.com',
                'role' => 'Doctor',
                'status' => 'Inactive',
                'last_login' => '2024-01-10 09:20:00',
                'patients_count' => 18,
            ],
            [
                'id' => 5,
                'name' => 'Admin User',
                'email' => 'admin@therapist-system.com',
                'role' => 'Admin',
                'status' => 'Active',
                'last_login' => '2024-01-15 16:00:00',
                'patients_count' => 0,
            ],
        ];
    }
}
