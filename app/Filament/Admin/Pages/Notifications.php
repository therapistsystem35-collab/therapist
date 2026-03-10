<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class Notifications extends Page
{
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

    public function content(Schema $schema): Schema
    {
        $notifications = $this->getDummyNotifications();
        $total = count($notifications);
        $unread = collect($notifications)->where('read', false)->count();
        $warnings = collect($notifications)->where('type', 'warning')->count();

        $notificationCards = array_map(function (array $n): Section {
            return Section::make()
                ->contained()
                ->schema([
                    Text::make($n['title'])->size(TextSize::Small)->weight(FontWeight::SemiBold),
                    Text::make($n['message'])->size(TextSize::Small)->color('gray'),
                    Text::make($n['timestamp'])->size(TextSize::ExtraSmall)->color('gray'),
                    Text::make(ucfirst($n['type']))->size(TextSize::ExtraSmall)->badge()->color(
                        match ($n['type']) {
                            'success' => 'success',
                            'warning' => 'warning',
                            'danger' => 'danger',
                            default => 'info',
                        }
                    ),
                ]);
        }, $notifications);

        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('System alerts and notifications.')->size(TextSize::Small)->color('gray'),
                    Grid::make(['default' => 1, 'sm' => 3])
                        ->schema([
                            Section::make()->contained()->icon('heroicon-o-bell')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $total)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Total Notifications')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-envelope')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $unread)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Unread')->size(TextSize::Small)->color('gray'),
                                ]),
                            Section::make()->contained()->icon('heroicon-o-exclamation-triangle')->iconColor('primary')
                                ->schema([
                                    Text::make((string) $warnings)->size(TextSize::Large)->weight(FontWeight::Bold),
                                    Text::make('Warnings')->size(TextSize::Small)->color('gray'),
                                ]),
                        ]),
                    Section::make('Notification List')
                        ->contained()
                        ->schema($notificationCards),
                ]),
        ]);
    }

    /** @return array<int, array{id: int, type: string, title: string, message: string, timestamp: string, read: bool}> */
    protected function getDummyNotifications(): array
    {
        return [
            ['id' => 1, 'type' => 'warning', 'title' => 'Backup Pending', 'message' => 'Scheduled backup has not run in the last 24 hours', 'timestamp' => '2024-01-15 14:30:00', 'read' => false],
            ['id' => 2, 'type' => 'info', 'title' => 'New User Registration', 'message' => 'Dr. Sarah Johnson has completed registration', 'timestamp' => '2024-01-15 12:15:00', 'read' => false],
            ['id' => 3, 'type' => 'success', 'title' => 'System Update Complete', 'message' => 'Database migration completed successfully', 'timestamp' => '2024-01-15 10:00:00', 'read' => true],
            ['id' => 4, 'type' => 'danger', 'title' => 'Storage Warning', 'message' => 'Storage usage is at 85% capacity', 'timestamp' => '2024-01-14 18:45:00', 'read' => false],
            ['id' => 5, 'type' => 'info', 'title' => 'Monthly Report Generated', 'message' => 'December 2023 report is now available', 'timestamp' => '2024-01-14 08:00:00', 'read' => true],
        ];
    }
}
