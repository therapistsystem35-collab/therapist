<?php

namespace App\Providers\Filament;

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use App\Core\Filament\PanelNavigationSearchIndexBuilder;
use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Http\Middleware\ApplyContentSecurityPolicy;
use App\Http\Middleware\AssignCspNonce;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Http\Controllers\Exports\AdminExportController;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin-dashboard')
            ->login(false)
            ->brandName('TheraLink')
            ->brandLogo(asset('Images/Logo-dashboards.png') . '?v=' . filemtime(public_path('Images/Logo-dashboards.png')))
            ->favicon(asset('Images/icon.png'))
            ->brandLogoHeight('55px')
            ->colors([
                'primary' => '#3E6AB3',
                'success' => '#4CAF93',
            ])
            ->defaultAvatarProvider(TheraLinkUiAvatarsProvider::class)
            ->collapsibleNavigationGroups(true)
            ->navigationGroups([
                NavigationGroup::make('People')
                    ->label('People')
                    ->collapsible(),
                NavigationGroup::make('Library')
                    ->label('Library')
                    ->collapsible(),
                NavigationGroup::make('Business')
                    ->label('Business')
                    ->collapsible(),
                NavigationGroup::make('System')
                    ->label('System')
                    ->collapsible(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->navigationItems([
                NavigationItem::make('Logs')
                    ->url((string) config('logging.channels.logbull.ui_url', 'http://localhost:4005'))
                    ->openUrlInNewTab()
                    ->icon('heroicon-o-document-text')
                    ->group('System')
                    ->sort(32)
                    ->visible(fn (): bool => filled(config('logging.channels.logbull.project_id'))),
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
                EnsureUserIsAdmin::class,
            ])
            ->authenticatedRoutes(function (): void {
                Route::get('/exports/analytics', [AdminExportController::class, 'analytics'])
                    ->name('exports.analytics');
                Route::get('/exports/patients', [AdminExportController::class, 'patients'])
                    ->name('exports.patients');
            })
            ->spa()
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('components.csp-bootstrap')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.admin.css-gate-critical')->render())
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => view('filament.admin.styles')->render())
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): string => view('filament.shared.panel-page-search', [
                    'pages' => app(PanelNavigationSearchIndexBuilder::class)->build(),
                    'panelId' => filament()->getId(),
                ])->render(),
            )
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('filament.shared.loading-body')->render())
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('filament.admin.css-gate-body')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.panel-page-search-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.loading-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.lebanon-phone-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.form-modal-scripts')->render());
    }
}
