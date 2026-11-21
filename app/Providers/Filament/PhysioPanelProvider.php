<?php

namespace App\Providers\Filament;

use App\Core\Auth\Middleware\BlockDuringMaintenance;
use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use App\Core\Auth\Middleware\RecordUserLastSeen;
use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Settings;
use App\Filament\Physio\Support\PhysioStyleRegistry;
use App\Http\Controllers\Exports\PhysioExportController;
use App\Http\Controllers\Exports\PhysioExportDownloadController;
use App\Http\Middleware\ApplyContentSecurityPolicy;
use App\Http\Middleware\AssignCspNonce;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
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
                'primary' => '#1A6B9E',
                'success' => '#639922',
            ])
            ->defaultAvatarProvider(TheraLinkUiAvatarsProvider::class)
            ->darkMode(false)
            ->topbar(false)
            ->navigation(false)
            ->navigationGroups([
                NavigationGroup::make('Clinical')
                    ->label('Clinical'),
                NavigationGroup::make('Business')
                    ->label('Business'),
                NavigationGroup::make('Account')
                    ->label('Account'),
            ])
            ->maxContentWidth(Width::None)
            ->userMenuItems([
                'account' => fn (Action $action): Action => $action
                    ->label(filament()->getUserName(filament()->auth()->user()))
                    ->icon(null)
                    ->url(null),
                Action::make('accountSettings')
                    ->label('Account Settings')
                    ->icon('heroicon-o-user-circle')
                    ->url(fn (): string => Settings::getUrl(['section' => 'account'], panel: 'physio'))
                    ->visible(function (): bool {
                        $user = filament()->auth()->user();

                        return $user instanceof User
                            && $user->isPhysioTherapist()
                            && (bool) $user->is_active
                            && (
                                TherapistSubscriptionGuard::canUsePanelFeatures($user)
                                || TherapistSubscriptionGuard::isLockedOut($user)
                            );
                    })
                    ->sort(-10),
                'logout' => fn (Action $action): Action => $action
                    ->label('Sign out'),
            ])
            ->discoverPages(in: app_path('Filament/Physio/Pages'), for: 'App\Filament\Physio\Pages')
            ->discoverPages(in: app_path('Filament/Physio/Patients/Pages'), for: 'App\Filament\Physio\Patients\Pages')
            ->discoverPages(in: app_path('Filament/Physio/Templates'), for: 'App\Filament\Physio\Templates')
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
                BlockDuringMaintenance::class,
            ])
            ->authMiddleware([
                FilamentRedirectToLogin::class,
                EnsureUserIsPhysioTherapist::class,
                RecordUserLastSeen::class,
            ])
            ->authenticatedRoutes(function (): void {
                Route::post('/exports/analytics/pdf', [PhysioExportController::class, 'analyticsPdf'])
                    ->name('exports.analytics.pdf');
                Route::post('/exports/analytics/xlsx', [PhysioExportController::class, 'analyticsXlsx'])
                    ->name('exports.analytics.xlsx');
                Route::post('/exports/unbooked-patients', [PhysioExportController::class, 'unbookedPatients'])
                    ->name('exports.unbooked-patients');
                Route::post('/exports/patient-record', [PhysioExportController::class, 'patientRecord'])
                    ->name('exports.patient-record');
                Route::post('/exports/case-report', [PhysioExportController::class, 'caseReport'])
                    ->name('exports.case-report');
                Route::post('/exports/income-statement', [PhysioExportController::class, 'incomeStatement'])
                    ->name('exports.income-statement');
                Route::post('/exports/appointments/day', [PhysioExportController::class, 'appointmentsDay'])
                    ->name('exports.appointments.day');
                Route::post('/exports/appointments/week', [PhysioExportController::class, 'appointmentsWeek'])
                    ->name('exports.appointments.week');
                Route::post('/exports/appointments/month', [PhysioExportController::class, 'appointmentsMonth'])
                    ->name('exports.appointments.month');
                Route::get('/physio-exports/{exportRequest}/download', PhysioExportDownloadController::class)
                    ->name('exports.download');
            })
            ->spa()
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('components.csp-bootstrap')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.physio.theme-bootstrap')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.physio.sidebar-store-script')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.shared.css-gate-critical')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.physio.ui-prefs-script')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.physio.partials.modal-draft-js')->render())
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                function (array $data = []): string {
                    $livewire = $data['livewire'] ?? null;

                    return view('filament.physio.styles', [
                        'stylesheets' => PhysioStyleRegistry::resolve($livewire),
                    ])->render();
                },
            )
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => view('filament.physio.content-shell-start')->render())
            ->renderHook(PanelsRenderHook::CONTENT_END, fn (): string => view('filament.physio.content-shell-end')->render())
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.physio.referral-gift-mount')->render(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.physio.expiry-notice-mount')->render(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.physio.daily-briefing-mount')->render(),
            )
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('components.loading.css-gate')->render())
            ->renderHook(PanelsRenderHook::LAYOUT_START, fn (): string => view('filament.physio.laralcn.shell-open')->render())
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn (): string => view('filament.physio.laralcn.shell-close')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.laralcn.collapsed-groups-script', [
                'navGroups' => \Filament\Facades\Filament::getNavigation(),
            ])->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.panel-page-search-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.loading-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.web-vitals-rum')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.flag-searchable-select-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.physio.first-letter-capitalize-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.physio.panel-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.filament-realtime-echo')->render());
    }
}
