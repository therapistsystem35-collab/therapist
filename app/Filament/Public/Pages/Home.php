<?php

declare(strict_types=1);

namespace App\Filament\Public\Pages;

use App\Http\Controllers\PublicSite\HomeController;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Illuminate\Support\Facades\Route;

final class Home extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    public static function registerRoutes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        Route::get('/', HomeController::class)->name('pages.home');
    }
}
