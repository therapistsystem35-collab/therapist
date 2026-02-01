<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class SystemSettings extends Page
{
    protected string $view = 'filament.pages.system-settings';

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-cog-6-tooth';
    }

    protected static ?string $navigationLabel = 'System Settings';

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): ?string
    {
        return 'System';
    }

    public function getTitle(): string
    {
        return 'System Settings';
    }

    public function getDummySettings(): array
    {
        return [
            'General' => [
                'Site Name' => 'Therapist Management System',
                'Site URL' => 'https://therapist-system.local',
                'Timezone' => 'Asia/Beirut',
                'Language' => 'English',
                'Date Format' => 'Y-m-d',
            ],
            'Email' => [
                'SMTP Host' => 'smtp.example.com',
                'SMTP Port' => '587',
                'From Email' => 'noreply@therapist-system.com',
                'From Name' => 'Therapist System',
            ],
            'Storage' => [
                'Storage Driver' => 'S3',
                'Bucket Name' => 'therapist-system-storage',
                'Region' => 'us-east-1',
                'Max File Size' => '10 MB',
            ],
            'Security' => [
                'Two-Factor Auth' => 'Enabled',
                'Session Timeout' => '30 minutes',
                'Password Policy' => 'Strong',
                'IP Whitelist' => 'Disabled',
            ],
            'Backup' => [
                'Auto Backup' => 'Enabled',
                'Backup Frequency' => 'Daily',
                'Last Backup' => '2024-01-15 03:00:00',
                'Backup Retention' => '30 days',
            ],
        ];
    }
}
