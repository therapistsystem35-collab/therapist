<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Audit\Events\LoginAccountBlocked;
use App\Core\Audit\Events\LoginAccountLocked;
use App\Core\Audit\Listeners\RecordAdminUserAuditLogs;
use App\Core\Audit\Listeners\RecordLoginAuditLogs;
use App\Core\Audit\Listeners\RecordPaymentAmountAuditLogs;
use App\Core\Audit\Listeners\RecordSubscriptionPlanAuditLogs;
use App\Core\Audit\Listeners\UpdateLastLoginAt;
use App\Core\Auth\Listeners\IndexAuthenticatedSessionForRevocationListener;
use App\Core\Database\PostgresStatementTimeout;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Health\Listeners\CheckDependencyHealth;
use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\Listeners\ApplyPatientReminderPreferenceListener;
use App\Domains\Appointments\Listeners\ApplyReminderMessageStatusListener;
use App\Domains\Appointments\Listeners\RearmUpcomingRemindersOnTimezoneChangedListener;
use App\Domains\Appointments\Listeners\RearmUpcomingRemindersOnTimingChangedListener;
use App\Domains\Appointments\Listeners\ReconcileRemindersOnPlanChangedListener;
use App\Domains\Appointments\Listeners\RecordFailedReminderDeliveryListener;
use App\Domains\Appointments\Listeners\RecordReminderButtonReplyListener;
use App\Domains\Appointments\Listeners\RecordReminderMessageAcceptedListener;
use App\Domains\Appointments\Listeners\RecordReminderMessageRefusedListener;
use App\Domains\Automation\Events\WhatsAppButtonReplied;
use App\Domains\Automation\Events\WhatsAppMessageFailed;
use App\Domains\Automation\Events\WhatsAppSendDropped;
use App\Domains\Automation\Events\WhatsAppStatusReceived;
use App\Domains\Automation\Events\WhatsAppTemplateAccepted;
use App\Domains\Automation\Events\WhatsAppTemplateRefused;
use App\Domains\Automation\Listeners\RecordDroppedWhatsAppSendListener;
use App\Domains\Injuries\Events\CaseClosedWithReport;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Listeners\NotifyPatientTherapistLinkedListener;
use App\Domains\PatientPortal\Listeners\QueueCaseReportEmailOnCaseClosedListener;
use App\Domains\PatientPortal\Listeners\SendActivationMessageListener;
use App\Domains\Patients\Events\PatientAppointmentRemindersChanged;
use App\Domains\Patients\Events\PatientLinkedToExistingTherapist;
use App\Domains\Patients\Events\PatientTherapistCountIncreased;
use App\Domains\Subscriptions\Events\PaymentAmountUpdated;
use App\Domains\Subscriptions\Events\SubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\SubscriptionPlanDeleted;
use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Events\TherapistPlanChanged;
use App\Domains\Subscriptions\Listeners\BustAdminBillingCacheListener;
use App\Domains\Subscriptions\Listeners\BustPlanFeaturesCacheListener;
use App\Domains\Subscriptions\Listeners\QueuePlanTherapistsChangedOnAutomationEditListener;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Events\TherapistReminderTimingChanged;
use App\Domains\Therapists\Events\TherapistTimezoneChanged;
use App\Domains\Therapists\Listeners\NotifyPatientLimitAfterCountIncreaseListener;
use App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener;
use App\Domains\Users\Events\AdminUserCreated;
use App\Domains\Users\Events\AdminUserUpdated;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Events\ConnectionEstablished;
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
        $this->app->singleton(\App\Core\Audit\Presentation\ActivityPresenterRegistry::class);
        $this->app->singleton(\App\Core\Audit\Presentation\ActivityEntityResolverRegistry::class);

        // Scoped: its report-once memo resets per request / queued job.
        $this->app->scoped(
            \App\Domains\Appointments\Interface\Services\IAppointmentClock::class,
            \App\Domains\Appointments\Services\AppointmentClock::class,
        );

        $this->app->bind(
            \App\Domains\Therapists\Interface\Support\IGoogleMapsUrlParser::class,
            \App\Domains\Therapists\Support\GoogleMapsUrlParser::class,
        );

        $this->app->bind(
            \App\Domains\Therapists\Interface\Support\IClinicLocationLinkResolver::class,
            \App\Domains\Therapists\Support\ClinicLocationLinkResolver::class,
        );

        $this->app->bind(
            \App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway::class,
            \App\Domains\Subscriptions\Gateways\DemoSubscriptionPaymentGateway::class,
        );

        $this->app->bind(
            \App\Core\Security\Interface\Services\ITurnstileService::class,
            function ($app) {
                if ($app->environment('testing')) {
                    return new class implements \App\Core\Security\Interface\Services\ITurnstileService
                    {
                        public function verify(string $token, ?string $remoteIp = null): \App\Core\Security\DTO\TurnstileVerificationResult
                        {
                            return new \App\Core\Security\DTO\TurnstileVerificationResult(
                                success: trim($token) !== '',
                            );
                        }
                    };
                }

                return new \App\Core\Security\Services\TurnstileService;
            },
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        app(\App\Core\Bootstrap\AssertProductionInfraConfiguration::class)($this->app);

        \App\Domains\Users\Models\User::observe(
            \App\Domains\Users\Observers\UserObserver::class,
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

        // Same as @arabicText, plus a column width in characters: @arabicTextWrapped($text, 80).
        \Illuminate\Support\Facades\Blade::directive('arabicTextWrapped', function (string $expression) {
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
            \App\Core\Audit\Models\AuditLog::class,
            \App\Core\Audit\Policies\AuditLogPolicy::class,
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Core\Audit\Models\SystemError::class,
            \App\Core\Audit\Policies\SystemErrorPolicy::class,
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Core\AgenticAi\Models\CaseAgentBrief::class,
            \App\Core\AgenticAi\Policies\CaseAgentBriefPolicy::class,
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Core\AgenticAi\Models\CaseAgentBriefRequest::class,
            \App\Core\AgenticAi\Policies\CaseAgentBriefRequestPolicy::class,
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Core\AgenticAi\Models\CaseAgentBriefLimit::class,
            \App\Core\AgenticAi\Policies\CaseAgentBriefLimitPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\PublicIntake\Submissions\Models\ContactSubmission::class,
            \App\Domains\PublicIntake\Submissions\Policies\ContactSubmissionPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Exports\Models\PatientExportRequest::class,
            \App\Domains\Exports\Policies\PatientExportRequestPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Automation\Models\OutboundMessage::class,
            \App\Domains\Automation\Policies\OutboundMessagePolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\Appointments\Models\AppointmentReminderMessage::class,
            \App\Domains\Appointments\Policies\AppointmentReminderMessagePolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead::class,
            \App\Domains\PublicIntake\TherapistLeads\Policies\TherapistLeadPolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\CompanyExpenses\Models\CompanyExpense::class,
            \App\Domains\CompanyExpenses\Policies\CompanyExpensePolicy::class,
        );

        \Illuminate\Support\Facades\Gate::policy(
            \App\Domains\CompanyExpenses\Models\ExpenseCategory::class,
            \App\Domains\CompanyExpenses\Policies\ExpenseCategoryPolicy::class,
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
            \App\Domains\Exports\Models\AdminExportRequest::class,
            \App\Domains\Exports\Policies\AdminExportRequestPolicy::class,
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
        \Illuminate\Support\Facades\Gate::define(
            'runCatalogSeeder',
            static fn (\App\Domains\Users\Models\User $user): bool => $user->isAdmin(),
        );

        View::composer('*', function (\Illuminate\View\View $view): void {
            if (! $view->offsetExists('cspNonce')) {
                $view->with('cspNonce', Vite::cspNonce() ?? Vite::useCspNonce());
            }
        });

        // Role-aware 404. The exception handler renders it as errors::404, view('errors.404') as the
        // dotted name. resolve() never throws; the guest version is the fallback for anything else.
        View::composer(['errors.404', 'errors::404'], function (\Illuminate\View\View $view): void {
            try {
                $context = \App\Core\ErrorPages\NotFoundPageContext::resolve(app()->bound('request') ? request() : null);
            } catch (\Throwable) {
                $context = \App\Core\ErrorPages\NotFoundPageContext::guest();
            }

            $view->with('notFound', $context);
        });

        Event::listen(AdminUserCreated::class, [RecordAdminUserAuditLogs::class, 'handleCreated']);
        Event::listen(AdminUserUpdated::class, [RecordAdminUserAuditLogs::class, 'handleUpdated']);

        Event::listen(SubscriptionPlanCreated::class, [RecordSubscriptionPlanAuditLogs::class, 'handleCreated']);
        Event::listen(SubscriptionPlanUpdated::class, [RecordSubscriptionPlanAuditLogs::class, 'handleUpdated']);
        Event::listen(SubscriptionPlanUpdated::class, BustPlanFeaturesCacheListener::class);
        // After the cache bust: the queued reconcile must read the plan's new features.
        Event::listen(SubscriptionPlanUpdated::class, QueuePlanTherapistsChangedOnAutomationEditListener::class);
        Event::listen(SubscriptionPlanDeleted::class, [RecordSubscriptionPlanAuditLogs::class, 'handleDeleted']);

        Event::listen(PaymentAmountUpdated::class, RecordPaymentAmountAuditLogs::class);
        Event::listen(PaymentAmountUpdated::class, BustAdminBillingCacheListener::class);

        Event::listen(PatientPortalAccountCreated::class, SendActivationMessageListener::class);

        Event::listen(TherapistAccountCreated::class, SendTherapistActivationMessageListener::class);
        Event::listen(TherapistAccountCreated::class, \App\Domains\PublicIntake\TherapistLeads\Listeners\LinkTherapistLeadOnTherapistCreatedListener::class);

        Event::listen(PatientTherapistCountIncreased::class, NotifyPatientLimitAfterCountIncreaseListener::class);
        Event::listen(PatientLinkedToExistingTherapist::class, NotifyPatientTherapistLinkedListener::class);
        Event::listen(CaseClosedWithReport::class, QueueCaseReportEmailOnCaseClosedListener::class);
        Event::listen(TherapistReminderTimingChanged::class, RearmUpcomingRemindersOnTimingChangedListener::class);
        Event::listen(TherapistTimezoneChanged::class, RearmUpcomingRemindersOnTimezoneChangedListener::class);
        Event::listen(TherapistPlanChanged::class, ReconcileRemindersOnPlanChangedListener::class);
        Event::listen(PatientAppointmentRemindersChanged::class, ApplyPatientReminderPreferenceListener::class);
        Event::listen(WhatsAppMessageFailed::class, RecordFailedReminderDeliveryListener::class);
        Event::listen(WhatsAppTemplateAccepted::class, RecordReminderMessageAcceptedListener::class);
        Event::listen(WhatsAppTemplateRefused::class, RecordReminderMessageRefusedListener::class);
        Event::listen(WhatsAppStatusReceived::class, ApplyReminderMessageStatusListener::class);
        Event::listen(WhatsAppSendDropped::class, RecordDroppedWhatsAppSendListener::class);
        Event::listen(WhatsAppButtonReplied::class, RecordReminderButtonReplyListener::class);

        Event::listen(DiagnosingHealth::class, CheckDependencyHealth::class);

        Event::listen(Login::class, UpdateLastLoginAt::class);
        Event::listen(Login::class, IndexAuthenticatedSessionForRevocationListener::class);
        Event::listen(Failed::class, [RecordLoginAuditLogs::class, 'handleLoginFailed']);
        Event::listen(LoginAccountLocked::class, [RecordLoginAuditLogs::class, 'handleAccountLocked']);
        Event::listen(LoginAccountBlocked::class, [RecordLoginAuditLogs::class, 'handleAccountBlocked']);

        // Map and contact buttons of WhatsApp appointment messages (/map/{code}, /contact/{code}).
        \Illuminate\Support\Facades\RateLimiter::for(
            'appointment-links',
            function (\Illuminate\Http\Request $request): \Illuminate\Cache\RateLimiting\Limit {
                return \Illuminate\Cache\RateLimiting\Limit::perMinute((int) config('appointment_links.per_minute'))->by((string) $request->ip());
            },
        );

        // Meta WhatsApp webhook. Meta sends in bursts; generous, but not unbounded.
        \Illuminate\Support\Facades\RateLimiter::for(
            'meta-webhook',
            function (\Illuminate\Http\Request $request): \Illuminate\Cache\RateLimiting\Limit {
                return \Illuminate\Cache\RateLimiting\Limit::perMinute(600)->by((string) $request->ip());
            },
        );

        // Patient portal DomPDF view/download routes (PatientPanelProvider).
        // 10/min/user — expensive DomPDF renders must not be hammered.
        \Illuminate\Support\Facades\RateLimiter::for(
            'pdf-exports',
            function (\Illuminate\Http\Request $request): \Illuminate\Cache\RateLimiting\Limit {
                $key = (string) ($request->user()?->getAuthIdentifier() ?: $request->ip());

                return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by($key);
            },
        );

        // Physio/Admin exercise JSON islands (routes/web.php). Configurable so
        // Feature rate-limit tests can use a small ceiling without changing prod.
        \Illuminate\Support\Facades\RateLimiter::for(
            'exercises-api',
            function (\Illuminate\Http\Request $request): \Illuminate\Cache\RateLimiting\Limit {
                $max = max(1, (int) config('theralink.rate_limits.exercises_api_per_minute', 60));
                $key = (string) ($request->user()?->getAuthIdentifier() ?: $request->ip());

                return \Illuminate\Cache\RateLimiting\Limit::perMinute($max)->by($key);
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

        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            PostgresStatementTimeout::applyDefaults($event->connection);
        });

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
                    // No raw trace here: the reporter writes the exception's own trace, without call arguments.
                ], $event->exception);
            });
        }
    }
}
