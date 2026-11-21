<?php

namespace App\Providers\Filament;

use App\Core\Auth\Middleware\EnsureUserIsAdmin;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use App\Core\Auth\Middleware\RecordUserLastSeen;
use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Filament\Admin\Pages\SystemSettings;
use App\Filament\Admin\Support\AdminScriptRegistry;
use App\Filament\Admin\Support\AdminStyleRegistry;
use App\Http\Controllers\Exports\AdminExportController;
use App\Http\Controllers\Exports\AdminExportDownloadController;
use App\Http\Controllers\Exports\TherapistExportDownloadController;
use App\Http\Middleware\ApplyContentSecurityPolicy;
use App\Http\Middleware\AssignCspNonce;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use Filament\FontProviders\LocalFontProvider;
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
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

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
            ->brandLogo(asset('Images/Logo-dashboards.webp').'?v='.filemtime(public_path('Images/Logo-dashboards.webp')))
            ->favicon('/favicon.ico?v='.filemtime(public_path('favicon.ico')))
            ->brandLogoHeight('55px')
            ->font(
                'Manrope',
                asset('css/filament/shared/manrope.css'),
                LocalFontProvider::class,
                [asset('fonts/manrope/manrope-latin-wght-normal.woff2')],
            )
            ->colors([
                'primary' => '#3E6AB3',
                'success' => '#639922',
            ])
            ->defaultAvatarProvider(TheraLinkUiAvatarsProvider::class)
            ->darkMode(false)
            ->topbar(false)
            ->navigation(false)
            ->collapsibleNavigationGroups(true)
            ->navigationGroups([
                NavigationGroup::make('People')
                    ->label('People')
                    ->collapsed(),
                NavigationGroup::make('Library')
                    ->label('Library')
                    ->collapsed(),
                NavigationGroup::make('Content')
                    ->label('Content')
                    ->collapsed(),
                NavigationGroup::make('Business')
                    ->label('Business')
                    ->collapsed(),
                NavigationGroup::make('System')
                    ->label('System')
                    ->collapsed(),
            ])
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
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
                RecordUserLastSeen::class,
            ])
            ->authenticatedRoutes(function (): void {
                Route::post('/exports/analytics', [AdminExportController::class, 'analytics'])
                    ->name('exports.analytics');
                Route::post('/exports/patients', [AdminExportController::class, 'patients'])
                    ->name('exports.patients');
                Route::post('/exports/contact-submissions', [AdminExportController::class, 'contactSubmissions'])
                    ->name('exports.contact-submissions');
                Route::get('/exports/{exportRequest}/download', AdminExportDownloadController::class)
                    ->name('exports.download');
                Route::get('/therapist-exports/{exportRequest}/download', TherapistExportDownloadController::class)
                    ->name('therapist-exports.download');
            })
            ->spa()
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('components.csp-bootstrap')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.shared.css-gate-critical')->render())
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                function (array $data = []): string {
                    $livewire = $data['livewire'] ?? null;

                    return view('filament.admin.partials.exercise-page-scripts', [
                        'include' => AdminScriptRegistry::needsExerciseScripts($livewire),
                    ])->render();
                },
            )
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                function (array $data = []): string {
                    $livewire = $data['livewire'] ?? null;

                    return view('filament.admin.styles', [
                        'stylesheets' => AdminStyleRegistry::resolve($livewire),
                    ])->render();
                },
            )
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('components.loading.css-gate')->render())
            ->renderHook(PanelsRenderHook::LAYOUT_START, fn (): string => view('filament.admin.laralcn.shell-open')->render())
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn (): string => view('filament.admin.laralcn.shell-close')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.laralcn.collapsed-groups-script', [
                'navGroups' => \Filament\Facades\Filament::getNavigation(),
            ])->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.panel-page-search-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.loading-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.web-vitals-rum')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.flag-searchable-select-scripts')->render())
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                function (array $data = []): string {
                    $livewire = $data['livewire'] ?? null;

                    return view('filament.shared.form-modal-scripts', [
                        'includeTherapistCreate' => AdminScriptRegistry::needsTherapistCreateScript($livewire),
                    ])->render();
                },
            )
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.filament-realtime-echo')->render())
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn (): string => app(MaintenanceModeService::class)->isOn()
                    ? view('filament.admin.partials.maintenance-banner', [
                        'settingsUrl' => SystemSettings::getUrl(),
                    ])->render()
                    : '',
            );
    }
}
