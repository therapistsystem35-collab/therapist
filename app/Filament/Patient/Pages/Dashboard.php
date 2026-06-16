<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use BackedEnum;
use Filament\Panel;
use Filament\Pages\Page;

class Dashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected string $view = 'filament.patient.pages.dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = 1;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);
    }

    /**
     * Root path — no slug needed.
     */
    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return '';
    }
}
