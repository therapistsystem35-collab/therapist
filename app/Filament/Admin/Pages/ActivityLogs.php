<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class ActivityLogs extends Page
{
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

    public function content(Schema $schema): Schema
    {
        $logs = $this->getDummyLogs();
        $total = count($logs);
        $success = collect($logs)->where('status', 'success')->count();
        $failed = collect($logs)->where('status', 'failed')->count();

        $tableRows = array_merge(
            [
                Grid::make(['default' => 2, 'md' => 6])
                    ->schema([
                        Text::make('Timestamp')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('User')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Action')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Details')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('IP Address')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                        Text::make('Status')->size(TextSize::Small)->weight(FontWeight::SemiBold),
                    ]),
            ],
            array_map(fn (array $log): Grid => Grid::make(['default' => 2, 'md' => 6])
                ->schema([
                    Text::make($log['timestamp'])->size(TextSize::Small)->color('gray'),
                    Text::make($log['user'])->size(TextSize::Small),
                    Text::make($log['action'])->size(TextSize::Small)->color('gray'),
                    Text::make($log['details'])->size(TextSize::Small)->color('gray'),
                    Text::make($log['ip_address'])->size(TextSize::Small)->color('gray'),
                    Text::make(ucfirst($log['status']))->size(TextSize::Small)->badge()->color($log['status'] === 'success' ? 'success' : 'gray'),
                ]), $logs)
        );

        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('View and audit system activity.')->size(TextSize::Small)->color('gray'),
                    Grid::make(['default' => 1, 'sm' => 3])
                        ->schema([
                            Section::make()->contained()->icon('heroicon-o-clipboard-document-list')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $total)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Total Logs')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-check-circle')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $success)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Successful Actions')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-x-circle')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $failed)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Failed Actions')->size(TextSize::Small)->color('gray'),
                                ]),
                        ]),
                    Section::make('Activity')
                        ->contained()
                        ->schema($tableRows),
                ]),
        ]);
    }

    /** @return array<int, array{id: int, timestamp: string, user: string, action: string, details: string, ip_address: string, status: string}> */
    protected function getDummyLogs(): array
    {
        return [
            ['id' => 1, 'timestamp' => '2024-01-15 16:45:23', 'user' => 'Dr. Sarah Johnson', 'action' => 'Created new patient record', 'details' => 'Patient: John Doe (ID: 1234)', 'ip_address' => '192.168.1.100', 'status' => 'success'],
            ['id' => 2, 'timestamp' => '2024-01-15 16:42:10', 'user' => 'Dr. Michael Chen', 'action' => 'Uploaded document', 'details' => 'X-ray scan for Patient ID: 1123', 'ip_address' => '192.168.1.105', 'status' => 'success'],
            ['id' => 3, 'timestamp' => '2024-01-15 16:38:55', 'user' => 'Emily Rodriguez', 'action' => 'Scheduled appointment', 'details' => 'Appointment for Patient ID: 1098', 'ip_address' => '192.168.1.102', 'status' => 'success'],
            ['id' => 4, 'timestamp' => '2024-01-15 16:35:12', 'user' => 'Admin User', 'action' => 'Updated system settings', 'details' => 'Changed email configuration', 'ip_address' => '192.168.1.1', 'status' => 'success'],
            ['id' => 5, 'timestamp' => '2024-01-15 16:25:30', 'user' => 'Dr. Ahmed Al-Mansouri', 'action' => 'Failed login attempt', 'details' => 'Invalid password', 'ip_address' => '192.168.1.108', 'status' => 'failed'],
        ];
    }
}
