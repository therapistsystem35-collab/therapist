<?php

namespace App\Providers\Filament;

use App\Core\Auth\Middleware\EnsureUserIsPhysioTherapist;
use App\Core\Auth\Middleware\FilamentRedirectToLogin;
use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Domains\Subscriptions\Addons\Interface\Services\IAddonAccessService;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use App\Http\Middleware\ApplyContentSecurityPolicy;
use App\Http\Middleware\AssignCspNonce;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use App\Filament\Physio\Pages\Settings;
use Filament\Actions\Action;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Http\Controllers\Exports\PhysioExportController;

class PhysioPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('physio')
            ->path('physio-dashboard')
            ->login(false)
            ->brandName('TheraLink')
            ->brandLogo(asset('Images/Logo-dashboards.png') . '?v=' . filemtime(public_path('Images/Logo-dashboards.png')))
            ->favicon('/Images/icon.png')
            ->brandLogoHeight('55px')
            ->colors([
                'primary' => '#207Fbf',
                'success' => '#4CAF93',
            ])
            ->defaultAvatarProvider(TheraLinkUiAvatarsProvider::class)
            ->darkMode(false)
            ->topbar(false)
            ->navigation(false)
            ->maxContentWidth(Width::None)
            ->collapsibleNavigationGroups(true)
            ->navigationGroups([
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
            ->authenticatedRoutes(function (): void {
                Route::get('/exports/analytics/pdf', [PhysioExportController::class, 'analyticsPdf'])
                    ->name('exports.analytics.pdf');
                Route::get('/exports/analytics/xlsx', [PhysioExportController::class, 'analyticsXlsx'])
                    ->name('exports.analytics.xlsx');
                Route::get('/exports/inactive-patients', [PhysioExportController::class, 'inactivePatients'])
                    ->name('exports.inactive-patients');
                Route::get('/exports/patient-record', [PhysioExportController::class, 'patientRecord'])
                    ->name('exports.patient-record');
                Route::get('/exports/case-report', [PhysioExportController::class, 'caseReport'])
                    ->name('exports.case-report');
                Route::get('/exports/income-statement', [PhysioExportController::class, 'incomeStatement'])
                    ->name('exports.income-statement');
                Route::get('/exports/appointments/day', [PhysioExportController::class, 'appointmentsDay'])
                    ->name('exports.appointments.day');
                Route::get('/exports/appointments/week', [PhysioExportController::class, 'appointmentsWeek'])
                    ->name('exports.appointments.week');
                Route::get('/exports/appointments/month', [PhysioExportController::class, 'appointmentsMonth'])
                    ->name('exports.appointments.month');
            })
            ->spa()
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('components.csp-bootstrap')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.physio.css-gate-critical')->render())
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.physio.ui-prefs-script')->render())
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): string => view('filament.physio.styles')->render())
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => request()->is('physio-dashboard/patients*')
                    ? view('filament.shared.tabler-icons-webfont', ['push' => false])->render()
                    : '',
            )
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => view('filament.physio.content-shell-start')->render())
            ->renderHook(PanelsRenderHook::CONTENT_END, fn (): string => view('filament.physio.content-shell-end')->render())
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                function (array $scopes = []): string {
                    $scope = $scopes[0] ?? null;
                    $pageClass = null;
                    $context = [];

                    if (is_object($scope)) {
                        $pageClass = $scope::class;

                        if (isset($scope->patientId) && (int) $scope->patientId > 0) {
                            $context['patient_id'] = (int) $scope->patientId;
                        }

                        if (isset($scope->caseId) && (int) $scope->caseId > 0) {
                            $context['case_id'] = (int) $scope->caseId;
                        }

                        if (isset($scope->sessionId) && (int) $scope->sessionId > 0) {
                            $context['session_id'] = (int) $scope->sessionId;
                        }
                    } elseif (is_string($scope) && $scope !== '') {
                        $pageClass = $scope;
                    }

                    return view('filament.physio.ai-assistant-page-marker', [
                        'pageClass' => $pageClass,
                        'contextJson' => $context === []
                            ? null
                            : json_encode($context, JSON_THROW_ON_ERROR),
                    ])->render();
                },
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                function (): string {
                    if (! config('ai-assistant.enabled')) {
                        return '';
                    }

                    $user = auth()->user();

                    if (! $user instanceof User || ! $user->isPhysioTherapist()) {
                        return '';
                    }

                    if (
                        config('ai-assistant.require_addon')
                        && ! app(IAddonAccessService::class)->hasActiveAddon((int) $user->id, 'ai')
                    ) {
                        return '';
                    }

                    return view('filament.physio.ai-assistant-widget-mount')->render();
                },
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.physio.referral-gift-mount')->render(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => view('filament.physio.expiry-notice-mount')->render(),
            )
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('filament.shared.loading-body')->render())
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('filament.physio.css-gate-body')->render())
            ->renderHook(PanelsRenderHook::LAYOUT_START, fn (): string => view('filament.physio.laralcn.shell-open')->render())
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn (): string => view('filament.physio.laralcn.shell-close')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.laralcn.collapsed-groups-script', [
                'navGroups' => \Filament\Facades\Filament::getNavigation(),
            ])->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.panel-page-search-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.loading-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.shared.flag-searchable-select-scripts')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => view('filament.physio.panel-scripts')->render());
    }
}
