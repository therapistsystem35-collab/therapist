<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class ActivityLogs extends Page
{
    protected string $view = 'filament.pages.activity-logs';

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-clipboard-document-list';
    }

    protected static ?string $navigationLabel = 'Activity Logs';

    protected static ?int $navigationSort = 4;

    public static function getNavigationGroup(): ?string
    {
        return 'System';
    }

    public function getTitle(): string
    {
        return 'Activity Logs';
    }

    public function getDummyLogs(): array
    {
        return [
            [
                'id' => 1,
                'timestamp' => '2024-01-15 16:45:23',
                'user' => 'Dr. Sarah Johnson',
                'action' => 'Created new patient record',
                'details' => 'Patient: John Doe (ID: 1234)',
                'ip_address' => '192.168.1.100',
                'status' => 'success',
            ],
            [
                'id' => 2,
                'timestamp' => '2024-01-15 16:42:10',
                'user' => 'Dr. Michael Chen',
                'action' => 'Uploaded document',
                'details' => 'X-ray scan for Patient ID: 1123',
                'ip_address' => '192.168.1.105',
                'status' => 'success',
            ],
            [
                'id' => 3,
                'timestamp' => '2024-01-15 16:38:55',
                'user' => 'Emily Rodriguez',
                'action' => 'Scheduled appointment',
                'details' => 'Appointment for Patient ID: 1098 on 2024-01-20',
                'ip_address' => '192.168.1.102',
                'status' => 'success',
            ],
            [
                'id' => 4,
                'timestamp' => '2024-01-15 16:35:12',
                'user' => 'Admin User',
                'action' => 'Updated system settings',
                'details' => 'Changed email configuration',
                'ip_address' => '192.168.1.1',
                'status' => 'success',
            ],
            [
                'id' => 5,
                'timestamp' => '2024-01-15 16:30:45',
                'user' => 'Dr. Sarah Johnson',
                'action' => 'Added clinical note',
                'details' => 'Progress note for Patient ID: 1234',
                'ip_address' => '192.168.1.100',
                'status' => 'success',
            ],
            [
                'id' => 6,
                'timestamp' => '2024-01-15 16:25:30',
                'user' => 'Dr. Ahmed Al-Mansouri',
                'action' => 'Failed login attempt',
                'details' => 'Invalid password',
                'ip_address' => '192.168.1.108',
                'status' => 'failed',
            ],
            [
                'id' => 7,
                'timestamp' => '2024-01-15 16:20:15',
                'user' => 'Dr. Michael Chen',
                'action' => 'Deleted document',
                'details' => 'Removed duplicate file for Patient ID: 1123',
                'ip_address' => '192.168.1.105',
                'status' => 'success',
            ],
            [
                'id' => 8,
                'timestamp' => '2024-01-15 16:15:00',
                'user' => 'Emily Rodriguez',
                'action' => 'Updated patient information',
                'details' => 'Changed contact details for Patient ID: 1098',
                'ip_address' => '192.168.1.102',
                'status' => 'success',
            ],
        ];
    }
}
