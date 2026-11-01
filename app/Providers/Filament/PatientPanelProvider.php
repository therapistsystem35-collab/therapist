<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Core\Auth\Middleware\EnsureUserIsPatient;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use App\Core\Auth\Middleware\RecordUserLastSeen;
use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Core\Support\EncryptedId;
use App\Domains\PatientPortal\Services\PatientReportViewService;
use App\Http\Controllers\Exports\PatientExportController;
use App\Http\Controllers\Spa\SpaController;
use App\Http\Middleware\ApplyContentSecurityPolicy;
use App\Http\Middleware\AssignCspNonce;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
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

class PatientPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('patient')
            ->path('patient-dashboard')
            ->login(null)
            ->brandName('TheraLink · Patient Portal')
            ->brandLogo(asset('Images/Logo-dashboards.webp').'?v='.filemtime(public_path('Images/Logo-dashboards.webp')))
            ->favicon('/favicon.ico?v='.filemtime(public_path('favicon.ico')))
            ->brandLogoHeight('50px')
            ->font(
                'Manrope',
                asset('css/filament/shared/manrope.css'),
                LocalFontProvider::class,
                [asset('fonts/manrope/manrope-latin-wght-normal.woff2')],
            )
            ->colors([
                'primary' => '#0EA5E9',
                'success' => '#639922',
            ])
            ->defaultAvatarProvider(TheraLinkUiAvatarsProvider::class)
            ->darkMode(false)
            ->topbar(false)
            ->navigation(false)
            ->navigationItems([
                NavigationItem::make('Home')
                    ->icon('heroicon-o-home')
                    ->sort(1)
                    ->url('/patient-dashboard'),
                NavigationItem::make('Notifications')
                    ->icon('heroicon-o-bell')
                    ->sort(5)
                    ->url('/patient-dashboard/notifications'),
                NavigationItem::make('Profile')
                    ->icon('heroicon-o-user-circle')
                    ->sort(5)
                    ->url('/patient-dashboard/profile'),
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
                EnsureUserIsPatient::class,
                RecordUserLastSeen::class,
            ])
            ->authenticatedRoutes(function (): void {
                Route::middleware('throttle:pdf-exports')->group(function (): void {
                    Route::get('/view/case/{injuryId}', function (string $injuryId) {
                        $decodedInjuryId = EncryptedId::decode($injuryId);

                        $result = app(PatientReportViewService::class)
                            ->getCaseReportForViewing($decodedInjuryId, (int) auth()->id());

                        return response($result['pdf']->output(), 200, [
                            'Content-Type' => 'application/pdf',
                            'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
                        ]);
                    })->name('report.case.view');

                    Route::get('/view/session/{sessionId}', function (string $sessionId) {
                        $decodedSessionId = EncryptedId::decode($sessionId);

                        $result = app(PatientReportViewService::class)
                            ->getSessionReportForViewing($decodedSessionId, (int) auth()->id());

                        return response($result['pdf']->output(), 200, [
                            'Content-Type' => 'application/pdf',
                            'Content-Disposition' => 'inline; filename="'.$result['filename'].'"',
                        ]);
                    })->name('report.session.view');

                    Route::get('/exports/case/{injuryId}', [PatientExportController::class, 'caseReport'])
                        ->name('exports.case');
                    Route::get('/exports/session/{sessionId}', [PatientExportController::class, 'sessionReport'])
                        ->name('exports.session');
                    Route::get('/exports/{exportRequest}/download', \App\Http\Controllers\Exports\PatientExportDownloadController::class)
                        ->name('exports.download');
                });

                // The React app. Report and export routes above stay on their own actions.
                $spa = static function (string $uri, string $name): void {
                    Route::get($uri, SpaController::class)
                        ->defaults('panel', 'patient')
                        ->defaults('cutover', true)
                        ->name($name);
                };

                $spa('/profile', 'pages.profile');
                $spa('/notifications', 'pages.notifications');
                $spa('/book-appointment', 'pages.book-appointment');
                $spa('/therapist/{encryptedPatientId}', 'pages.therapist.{encryptedPatientId}');
                $spa('/case/{encryptedInjuryId}', 'pages.case.{encryptedInjuryId}');
            })
            ->spa()
            // Hooks must use null/global scope (not panel id). Filament matches
            // scoped hooks against page class names from getRenderHookScopes(), so
            // scoping to 'patient' silently skipped chrome CSS/scripts (Task 14).
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): string => view('components.csp-bootstrap')->render(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): string => view('filament.patient.theme-bootstrap')->render(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): string => view('filament.shared.css-gate-critical')->render(),
            )
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => view('filament.patient.styles')->render(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn (): string => view('components.loading.css-gate')->render(),
            )
            ->renderHook(
                PanelsRenderHook::LAYOUT_START,
                fn (): string => view('filament.patient.laralcn.shell-open')->render(),
            )
            ->renderHook(
                PanelsRenderHook::LAYOUT_END,
                fn (): string => view('filament.patient.laralcn.shell-close')->render(),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => view('filament.shared.laralcn.collapsed-groups-script', [
                    'navGroups' => \Filament\Facades\Filament::getNavigation(),
                ])->render(),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => view('filament.shared.panel-page-search-scripts')->render(),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => view('filament.shared.loading-scripts')->render(),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => view('filament.shared.web-vitals-rum')->render(),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => view('filament.shared.flag-searchable-select-scripts')->render(),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => view('filament.shared.filament-realtime-echo')->render(),
            );
    }
}
