<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Notifications extends Page
{
    protected string $view = 'filament.pages.notifications';

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-bell';
    }

    protected static ?string $navigationLabel = 'Notifications';

    protected static ?int $navigationSort = 5;

    public static function getNavigationGroup(): ?string
    {
        return 'System';
    }

    public function getTitle(): string
    {
        return 'System Notifications';
    }

    public function getDummyNotifications(): array
    {
        return [
            [
                'id' => 1,
                'type' => 'warning',
                'title' => 'Backup Pending',
                'message' => 'Scheduled backup has not run in the last 24 hours',
                'timestamp' => '2024-01-15 14:30:00',
                'read' => false,
            ],
            [
                'id' => 2,
                'type' => 'info',
                'title' => 'New User Registration',
                'message' => 'Dr. Sarah Johnson has completed registration',
                'timestamp' => '2024-01-15 12:15:00',
                'read' => false,
            ],
            [
                'id' => 3,
                'type' => 'success',
                'title' => 'System Update Complete',
                'message' => 'Database migration completed successfully',
                'timestamp' => '2024-01-15 10:00:00',
                'read' => true,
            ],
            [
                'id' => 4,
                'type' => 'danger',
                'title' => 'Storage Warning',
                'message' => 'Storage usage is at 85% capacity',
                'timestamp' => '2024-01-14 18:45:00',
                'read' => false,
            ],
            [
                'id' => 5,
                'type' => 'info',
                'title' => 'Monthly Report Generated',
                'message' => 'December 2023 report is now available',
                'timestamp' => '2024-01-14 08:00:00',
                'read' => true,
            ],
            [
                'id' => 6,
                'type' => 'warning',
                'title' => 'Inactive User Alert',
                'message' => '5 users have not logged in for over 30 days',
                'timestamp' => '2024-01-13 16:20:00',
                'read' => false,
            ],
        ];
    }
}
