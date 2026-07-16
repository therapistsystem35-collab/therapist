<?php

namespace App\Providers\Filament;

use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use App\Core\Filament\PanelNavigationSearchIndexBuilder;
use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Http\Middleware\ApplyContentSecurityPolicy;
use App\Http\Middleware\AssignCspNonce;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use App\Filament\Physio\Pages\Settings;
use App\Filament\Physio\Patients\Pages\PatientSessionDetail;
use Filament\Actions\Action;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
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
            ->brandName('TheraLink')
            ->brandLogo(asset('Images/Logo-dashboards.png'))
            ->favicon(asset('Images/Logo-dashboards.png'))
            ->brandLogoHeight('55px')
            ->colors([
                'primary' => '#207Fbf',
                'success' => '#4CAF93',
            ])
            ->defaultAvatarProvider(TheraLinkUiAvatarsProvider::class)
            ->darkMode(false)
            ->collapsibleNavigationGroups(true)
            ->navigationGroups([
                NavigationGroup::make('Finance')
                    ->label('Finance')
                    ->collapsed(),
                NavigationGroup::make('System')
                    ->label('System')
                    ->collapsed(),
            ])
            ->userMenuItems([
                'account' => fn (Action $action): Action => $action
                    ->label(filament()->getUserName(filament()->auth()->user()))
                    ->icon(null)
                    ->url(null),
                Action::make('accountSettings')
                    ->label('Account Settings')
                    ->icon('heroicon-o-user-circle')
                    ->url(fn (): string => Settings::getUrl(['section' => 'account'], panel: 'physio'))
                    ->sort(-10),
                'logout' => fn (Action $action): Action => $action
                    ->label('Sign out'),
            ])
            ->discoverPages(in: app_path('Filament/Physio/Pages'), for: 'App\Filament\Physio\Pages')
            ->discoverPages(in: app_path('Filament/Physio/Patients/Pages'), for: 'App\Filament\Physio\Patients\Pages')
            ->pages([
                PatientSessionDetail::class,
            ])
            ->discoverPages(in: app_path('Filament/Physio/Templates'), for: 'App\Filament\Physio\Templates')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AssignCspNonce::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                ApplyContentSecurityPolicy::class,
                PreventSensitiveResponseCaching::class,
            ])
            ->authMiddleware([
                FilamentRedirectToLogin::class,
                EnsureUserIsPhysioTherapist::class,
            ])
            ->spa()
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('components.csp-bootstrap')->render())
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => view('filament.physio.styles')->render())
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): string => view('filament.shared.panel-page-search', [
                    'pages' => app(PanelNavigationSearchIndexBuilder::class)->build(),
                    'panelId' => filament()->getId(),
                ])->render(),
            )
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => view('filament.physio.content-shell-start')->render())
            ->renderHook(PanelsRenderHook::CONTENT_END, fn (): string => view('filament.physio.content-shell-end')->render())
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('filament.shared.loading-body')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.panel-page-search-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.loading-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.lebanon-phone-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.physio.panel-scripts')->render());
    }
}
