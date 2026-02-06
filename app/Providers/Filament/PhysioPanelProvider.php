<?php

namespace App\Providers\Filament;

use App\Http\Middleware\EnsureUserIsPhysioTherapist;
use App\Http\Middleware\FilamentRedirectToLogin;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class PhysioPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('physio')
            ->path('physio-dashboard')
            ->login(false)
            ->brandName('Thera-Link')
            ->colors([
                'primary' => '#207Fbf',
                'success' => '#4CAF93',
            ])
            ->discoverPages(in: app_path('Filament/Physio/Pages'), for: 'App\Filament\Physio\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                FilamentRedirectToLogin::class,
                EnsureUserIsPhysioTherapist::class,
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => view('filament.physio.styles')->render(), 'physio');
    }
}
