<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Auth\Listeners\IndexAuthenticatedSessionForRevocationListener;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Health\Listeners\CheckDependencyHealth;
use App\Core\Logging\LogRedactor;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Listeners\NotifyPatientTherapistLinkedListener;
use App\Domains\PatientPortal\Listeners\QueueCaseReportEmailOnCaseClosedListener;
use App\Domains\PatientPortal\Listeners\SendActivationMessageListener;
use App\Domains\Patients\Events\PatientLinkedToExistingTherapist;
use App\Domains\Patients\Events\PatientTherapistCountIncreased;
use App\Domains\Injuries\Events\CaseClosedWithReport;
use App\Domains\Subscriptions\Events\PaymentAmountUpdated;
use App\Domains\Subscriptions\Events\SubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\SubscriptionPlanDeleted;
use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Listeners\BustAdminBillingCacheListener;
use App\Domains\Subscriptions\Listeners\BustPlanFeaturesCacheListener;
use App\Domains\System_Loggings\Events\LoginAccountBlocked;
use App\Domains\System_Loggings\Events\LoginAccountLocked;
use App\Domains\System_Loggings\Listeners\RecordAdminUserAuditLogs;
use App\Domains\System_Loggings\Listeners\RecordLoginAuditLogs;
use App\Domains\System_Loggings\Listeners\RecordPaymentAmountAuditLogs;
use App\Domains\System_Loggings\Listeners\RecordSubscriptionPlanAuditLogs;
use App\Domains\System_Loggings\Listeners\UpdateLastLoginAt;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Events\TherapistReminderTimingChanged;
use App\Domains\Therapists\Listeners\NotifyPatientLimitAfterCountIncreaseListener;
use App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener;
use App\Domains\Appointments\Listeners\RearmUpcomingRemindersOnTimingChangedListener;
use App\Domains\Users\Events\AdminUserCreated;
use App\Domains\Users\Events\AdminUserUpdated;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway::class,
            \App\Domains\Subscriptions\Gateways\DemoSubscriptionPaymentGateway::class,
        );

        $this->app->bind(
            \App\Domains\Subscriptions\Whish\Services\Contracts\IWhishCheckoutService::class,
            \App\Domains\Subscriptions\Whish\Services\WhishCheckoutService::class,
        );

        $this->app->bind(
            \App\Core\Auth\Contracts\IPasswordRecoveryService::class,
            \App\Core\Auth\Services\PasswordRecoveryService::class,
        );

        $this->app->bind(
            \App\Core\Security\Interface\Services\ITurnstileService::class,
            function ($app) {
                if ($app->environment('testing')) {
                    return new class implements \App\Core\Security\Interface\Services\ITurnstileService {
                        public function verify(string $token, ?string $remoteIp = null): \App\Core\Security\DTO\TurnstileVerificationResult
                        {
                            return new \App\Core\Security\DTO\TurnstileVerificationResult(
                                success: trim($token) !== '',
                            );
                        }
                    };
                }

                return new \App\Core\Security\Services\TurnstileService();
            },
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Domains\Users\Models\User::observe(
            \App\Domains\Users\Observers\UserObserver::class,
        );

        \Livewire\Livewire::component(
            'app.filament.admin.livewire.therapist-subscription-history-table',
            \App\Filament\Admin\Livewire\TherapistSubscriptionHistoryTable::class,
        );

        \Livewire\Livewire::component(
            'app.filament.physio.livewire.subscription-history-table',
            \App\Filament\Physio\Livewire\SubscriptionHistoryTable::class,
        );

        \Livewire\Livewire::component(
            'app.filament.admin.livewire.therapist-validity-days-table',
            \App\Filament\Admin\Livewire\TherapistValidityDaysTable::class,
        );

        \Livewire\Livewire::component(
            'app.filament.admin.livewire.therapist-quota-limits-table',
            \App\Filament\Admin\Livewire\TherapistQuotaLimitsTable::class,
        );

        \Livewire\Livewire::component(
            'app.filament.admin.livewire.admin-payments-table',
            \App\Filament\Admin\Livewire\AdminPaymentsTable::class,
        );

        \Livewire\Livewire::component(
            'app.filament.physio.patients.livewire.case-session-panel',
            \App\Filament\Physio\Patients\Livewire\CaseSessionPanel::class,
        );

        \Illuminate\Support\Facades\Blade::directive('eid', function (string $expression) {
            return "<?php echo rawurlencode(\App\Core\Support\EncryptedId::encode($expression)); ?>";
        });

        \Illuminate\Support\Facades\Blade::directive('phoneDisplay', function (string $expression) {
            return "<?php echo e(app(\\App\\Domains\\Patients\\Support\\PhoneDisplayFormatter::class)->format($expression)); ?>";
        });

        \Illuminate\Support\Facades\Blade::directive('arabicText', function (string $expression) {
            return "<?php echo \\App\\Core\\Export\\ArabicTextShaper::render($expression); ?>";
        });

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Subscriptions\Models\SubscriptionPlan::class,
            \App\Domains\Subscriptions\Policies\SubscriptionPlanPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Subscriptions\Models\Subscription::class,
            \App\Domains\Subscriptions\Policies\SubscriptionPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Subscriptions\Models\Payment::class,
            \App\Domains\Subscriptions\Policies\PaymentPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Subscriptions\Addons\Models\AddonCatalog::class,
            \App\Domains\Subscriptions\Policies\AddonCatalogPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Settings\Models\AdminSetting::class,
            \App\Domains\Settings\Policies\AdminSettingPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\System_Loggings\Models\AuditLog::class,
            \App\Domains\System_Loggings\Policies\AuditLogPolicy::class,
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\System_Loggings\Models\SystemError::class,
            \App\Domains\System_Loggings\Policies\SystemErrorPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Contact\Models\ContactSubmission::class,
            \App\Domains\Contact\Policies\ContactSubmissionPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\TherapistLeads\Models\TherapistLead::class,
            \App\Domains\TherapistLeads\Policies\TherapistLeadPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\WaitingList\Models\WaitingListEntry::class,
            \App\Domains\WaitingList\Policies\WaitingListEntryPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Exercises\Models\Exercise::class,
            \App\Domains\Exercises\Policies\ExercisePolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Patients\Models\Patient::class,
            \App\Domains\Patients\Policies\PatientPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Injuries\Models\Injury::class,
            \App\Domains\Injuries\Policies\InjuryPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Sessions\Models\WorkoutSession::class,
            \App\Domains\Sessions\Policies\WorkoutSessionPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Appointments\Models\AppointmentSchedule::class,
            \App\Domains\Appointments\Policies\AppointmentPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Therapists\Models\TherapistProfile::class,
            \App\Domains\Therapists\Policies\TherapistProfilePolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Therapists\Models\QuotaLimit::class,
            \App\Domains\Therapists\Policies\QuotaLimitPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Therapists\Models\TherapistLocation::class,
            \App\Domains\Therapists\Policies\TherapistLocationPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Finance\Models\Transaction::class,
            \App\Domains\Finance\Policies\TransactionPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Finance\Models\TransactionCategory::class,
            \App\Domains\Finance\Policies\TransactionCategoryPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Templates\Models\Template::class,
            \App\Domains\Templates\Policies\TemplatePolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Users\Models\User::class,
            \App\Domains\Users\Policies\UserPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Notifications\Models\Notification::class,
            \App\Domains\Notifications\Policies\NotificationPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Storage\Models\FileUsage::class,
            \App\Domains\Storage\Policies\FileUsagePolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Exports\Models\PhysioExportRequest::class,
            \App\Domains\Exports\Policies\PhysioExportRequestPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Exports\Models\TherapistExportRequest::class,
            \App\Domains\Exports\Policies\TherapistExportRequestPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\PatientPortal\Models\AccountActivationToken::class,
            \App\Domains\PatientPortal\Policies\AccountActivationTokenPolicy::class,
        );

        // Non-model domain abilities (Phase 6) — no empty Policies/ folders.
        \Illuminate\Support\Facades\Gate::define(
            'downloadDatabaseBackup',
            static fn (\App\Domains\Users\Models\User $user): bool => $user->isAdmin(),
        );

        View::composer('*', function (\Illuminate\View\View $view): void {
            if (! $view->offsetExists('cspNonce')) {
                $view->with('cspNonce', Vite::cspNonce() ?? Vite::useCspNonce());
            }
        });

        Event::listen(AdminUserCreated::class, [RecordAdminUserAuditLogs::class, 'handleCreated']);
        Event::listen(AdminUserUpdated::class, [RecordAdminUserAuditLogs::class, 'handleUpdated']);

        Event::listen(SubscriptionPlanCreated::class, [RecordSubscriptionPlanAuditLogs::class, 'handleCreated']);
        Event::listen(SubscriptionPlanUpdated::class, [RecordSubscriptionPlanAuditLogs::class, 'handleUpdated']);
        Event::listen(SubscriptionPlanUpdated::class, BustPlanFeaturesCacheListener::class);
        Event::listen(SubscriptionPlanDeleted::class, [RecordSubscriptionPlanAuditLogs::class, 'handleDeleted']);

        Event::listen(PaymentAmountUpdated::class, RecordPaymentAmountAuditLogs::class);
        Event::listen(PaymentAmountUpdated::class, BustAdminBillingCacheListener::class);

        Event::listen(PatientPortalAccountCreated::class, SendActivationMessageListener::class);

        Event::listen(TherapistAccountCreated::class, SendTherapistActivationMessageListener::class);

        Event::listen(PatientTherapistCountIncreased::class, NotifyPatientLimitAfterCountIncreaseListener::class);
        Event::listen(PatientLinkedToExistingTherapist::class, NotifyPatientTherapistLinkedListener::class);
        Event::listen(CaseClosedWithReport::class, QueueCaseReportEmailOnCaseClosedListener::class);
        Event::listen(TherapistReminderTimingChanged::class, RearmUpcomingRemindersOnTimingChangedListener::class);

        Event::listen(DiagnosingHealth::class, CheckDependencyHealth::class);

        Event::listen(Login::class, UpdateLastLoginAt::class);
        Event::listen(Login::class, IndexAuthenticatedSessionForRevocationListener::class);
        Event::listen(Failed::class, [RecordLoginAuditLogs::class, 'handleLoginFailed']);
        Event::listen(LoginAccountLocked::class, [RecordLoginAuditLogs::class, 'handleAccountLocked']);
        Event::listen(LoginAccountBlocked::class, [RecordLoginAuditLogs::class, 'handleAccountBlocked']);

        \Illuminate\Support\Facades\RateLimiter::for(
            'appointment-reminders',
            function (): \Illuminate\Cache\RateLimiting\Limit {
                return \Illuminate\Cache\RateLimiting\Limit::perSecond(25)->by('twilio-whatsapp');
            },
        );

        Event::listen(
            \Illuminate\Auth\Events\Logout::class,
            function (\Illuminate\Auth\Events\Logout $event): void {
                if (! $event->user instanceof \App\Domains\Users\Models\User) {
                    return;
                }

                app(\App\Core\Auth\Actions\RevokeUserSessionsAction::class)
                    ->execute($event->user);
            }
        );

        if (config('app.env') !== 'testing') {
            DB::listen(function ($query): void {
                $threshold = (int) env('SLOW_QUERY_MS', 1000);
                if ($query->time >= $threshold) {
                    SystemErrorReporter::report(
                        'Slow query detected',
                        'warning',
                        LogRedactor::slowQueryContext($query->sql, $query->bindings, $query->time),
                    );
                }
            });

            Queue::failing(function (JobFailed $event): void {
                SystemErrorReporter::report('Queue job failed', 'error', [
                    'job' => $event->job->resolveName(),
                    'connection' => $event->connectionName,
                    'queue' => $event->job->getQueue(),
                    'exception' => $event->exception->getMessage(),
                    'trace' => $event->exception->getTraceAsString(),
                ], $event->exception);
            });
        }
    }
}
