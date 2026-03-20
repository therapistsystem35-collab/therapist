<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;

class Exercises extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?string $navigationLabel = 'Exercises';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'exercises';

    protected string $view = 'filament.physio.pages.exercises';

    public function getTitle(): string
    {
        return 'Exercises';
    }

    public function getSubheading(): ?string
    {
        return 'Manage your exercise library and assign to patients';
    }
}
