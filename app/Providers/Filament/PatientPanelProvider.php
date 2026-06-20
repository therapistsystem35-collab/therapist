<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class PatientPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('patient')
            ->path('patient-dashboard')
            ->brandName('TheraLink · Patient Portal')
            ->brandLogo(asset('Images/TheraLink-icon.png'))
            ->brandLogoHeight('50px')
            ->colors([
                'primary' => '#0EA5E9',
            ])
            ->darkMode(false)
            ->collapsibleNavigationGroups(false)
            ->navigationGroups([
                NavigationGroup::make('Account')->collapsible(false),
            ])
            ->discoverPages(
                in: app_path('Filament/Patient/Pages'),
                for: 'App\Filament\Patient\Pages',
            )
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
                EnsureUserIsPatient::class,
            ])
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => view('filament.patient.styles')->render(),
                'patient',
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn (): string => view('filament.patient.sidebar-footer')->render(),
                'patient',
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => view('filament.patient.temp-password-banner')->render(),
            );
    }
}
