<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;

class SystemSettings extends Page
{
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

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('Configure clinic and system preferences.')->size(TextSize::Small)->color('gray'),
                    Section::make('General Settings')
                        ->contained()
                        ->schema([
                            Grid::make(2)->schema([
                                Text::make('Site Name')->size(TextSize::Small)->color('gray'),
                                Text::make('Thera-Link')->size(TextSize::Small),
                                Text::make('Site URL')->size(TextSize::Small)->color('gray'),
                                Text::make('https://therapist-system.local')->size(TextSize::Small),
                                Text::make('Timezone')->size(TextSize::Small)->color('gray'),
                                Text::make('Asia/Beirut')->size(TextSize::Small),
                                Text::make('Language')->size(TextSize::Small)->color('gray'),
                                Text::make('English')->size(TextSize::Small),
                            ]),
                        ]),
                    Section::make('Email Settings')
                        ->contained()
                        ->schema([
                            Grid::make(2)->schema([
                                Text::make('SMTP Host')->size(TextSize::Small)->color('gray'),
                                Text::make('smtp.example.com')->size(TextSize::Small),
                                Text::make('SMTP Port')->size(TextSize::Small)->color('gray'),
                                Text::make('587')->size(TextSize::Small),
                                Text::make('From Email')->size(TextSize::Small)->color('gray'),
                                Text::make('noreply@therapist-system.com')->size(TextSize::Small),
                            ]),
                        ]),
                    Section::make('System Preferences')
                        ->contained()
                        ->schema([
                            Grid::make(2)->schema([
                                Text::make('Two-Factor Auth')->size(TextSize::Small)->color('gray'),
                                Text::make('Enabled')->size(TextSize::Small),
                                Text::make('Session Timeout')->size(TextSize::Small)->color('gray'),
                                Text::make('30 minutes')->size(TextSize::Small),
                                Text::make('System Status')->size(TextSize::Small)->color('gray'),
                                Text::make('All systems operational')->size(TextSize::Small)->color('success'),
                            ]),
                        ]),
                ]),
        ]);
    }
}
