<?php

namespace App\Filament\Admin\Pages;

use Filament\Panel;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;

class Dashboard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = -2;

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }

    public function getTitle(): string
    {
        return 'Dashboard';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // Header section
            Section::make('Welcome back, Admin')
                ->description("Here's what's happening in your clinic today.")
                ->contained(),

            // Stats cards grid (4 columns)
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->schema([
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-user-group')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('3')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Total Therapists')->size(TextSize::Small)->color('gray'),
                            Text::make('Active physiotherapists')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-users')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('6')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Total Patients')->size(TextSize::Small)->color('gray'),
                            Text::make('Currently in treatment')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-calendar-days')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('5')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make("Today's Appointments")->size(TextSize::Small)->color('gray'),
                            Text::make('Scheduled sessions')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                    Section::make()
                        ->contained()
                        ->icon('heroicon-o-clipboard-document-list')
                        ->iconColor('primary')
                        ->schema([
                            Text::make('6')->size(TextSize::Large)->weight(FontWeight::Bold),
                            Text::make('Pending Follow-ups')->size(TextSize::Small)->color('gray'),
                            Text::make('Upcoming appointments')->size(TextSize::ExtraSmall)->color('gray'),
                        ]),
                ]),

            // Two-column content
            Grid::make(['default' => 1, 'lg' => 2])
                ->schema([
                    Section::make('Clinic Activity Summary')
                        ->contained()
                        ->schema([
                            Text::make('Sessions This Week: 45')->size(TextSize::Small),
                            Text::make('+12% from last month')->size(TextSize::Small)->color('success'),
                            Text::make('New Patients: 8')->size(TextSize::Small),
                            Text::make('+5 this month')->size(TextSize::Small)->color('success'),
                            Text::make('Attendance Rate: 94%')->size(TextSize::Small),
                        ]),
                    Section::make('Top Performing Therapists')
                        ->contained()
                        ->schema([
                            Text::make('Dr. Michael Chen — 8 patients')->size(TextSize::Small),
                            Text::make('Dr. Emily Rodriguez — 6 patients')->size(TextSize::Small),
                            Text::make('Dr. James Wilson — 5 patients')->size(TextSize::Small),
                        ]),
                ]),
        ]);
    }
}
