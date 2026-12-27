<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Policies\CaseAgentBriefLimitPolicy;
use App\Core\AgenticAi\Policies\CaseAgentBriefPolicy;
use App\Core\AgenticAi\Policies\CaseAgentBriefRequestPolicy;
use App\Core\Audit\Events\LoginAccountBlocked;
use App\Core\Audit\Events\LoginAccountLocked;
use App\Core\Audit\Listeners\RecordAdminUserAuditLogs;
use App\Core\Audit\Listeners\RecordLoginAuditLogs;
use App\Core\Audit\Listeners\RecordPaymentAmountAuditLogs;
use App\Core\Audit\Listeners\RecordSubscriptionPlanAuditLogs;
use App\Core\Audit\Listeners\UpdateLastLoginAt;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Models\SystemError;
use App\Core\Audit\Policies\AuditLogPolicy;
use App\Core\Audit\Policies\SystemErrorPolicy;
use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Core\Audit\Presentation\ActivityPresenterRegistry;
use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Core\Auth\Listeners\IndexAuthenticatedSessionForRevocationListener;
use App\Core\Bootstrap\AssertProductionInfraConfiguration;
use App\Core\Database\PostgresStatementTimeout;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Health\Listeners\CheckDependencyHealth;
use App\Core\Health\Listeners\CheckRendererHealth;
use App\Core\Logging\LogRedactor;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Services\HttpRenderer;
use App\Core\Render\Testing\FakeRenderer;
use App\Core\Security\DTO\TurnstileVerificationResult;
use App\Core\Security\Interface\Services\ITurnstileService;
use App\Core\Security\Services\TurnstileService;
use App\Domains\Appointments\Listeners\ApplyPatientReminderPreferenceListener;
use App\Domains\Appointments\Listeners\ApplyReminderMessageStatusListener;
use App\Domains\Appointments\Listeners\RearmUpcomingRemindersOnTimezoneChangedListener;
use App\Domains\Appointments\Listeners\RearmUpcomingRemindersOnTimingChangedListener;
use App\Domains\Appointments\Listeners\ReconcileRemindersOnPlanChangedListener;
use App\Domains\Appointments\Listeners\RecordFailedReminderDeliveryListener;
use App\Domains\Appointments\Listeners\RecordReminderButtonReplyListener;
use App\Domains\Appointments\Listeners\RecordReminderMessageAcceptedListener;
use App\Domains\Appointments\Listeners\RecordReminderMessageRefusedListener;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Policies\AppointmentPolicy;
use App\Domains\Appointments\Policies\AppointmentReminderMessagePolicy;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Automation\Events\WhatsAppButtonReplied;
use App\Domains\Automation\Events\WhatsAppMessageFailed;
use App\Domains\Automation\Events\WhatsAppSendDropped;
use App\Domains\Automation\Events\WhatsAppStatusReceived;
use App\Domains\Automation\Events\WhatsAppTemplateAccepted;
use App\Domains\Automation\Events\WhatsAppTemplateRefused;
use App\Domains\Automation\Listeners\RecordDroppedWhatsAppSendListener;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Policies\OutboundMessagePolicy;
use App\Domains\CompanyExpenses\Models\CompanyExpense;
use App\Domains\CompanyExpenses\Models\ExpenseCategory;
use App\Domains\CompanyExpenses\Policies\CompanyExpensePolicy;
use App\Domains\CompanyExpenses\Policies\ExpenseCategoryPolicy;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Policies\ExercisePolicy;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Policies\AdminExportRequestPolicy;
use App\Domains\Exports\Policies\PatientExportRequestPolicy;
use App\Domains\Exports\Policies\PhysioExportRequestPolicy;
use App\Domains\Exports\Policies\TherapistExportRequestPolicy;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Policies\TransactionCategoryPolicy;
use App\Domains\Finance\Policies\TransactionPolicy;
use App\Domains\Injuries\Events\CaseClosedWithReport;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Policies\InjuryPolicy;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Policies\NotificationPolicy;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Listeners\NotifyPatientTherapistLinkedListener;
use App\Domains\PatientPortal\Listeners\QueueCaseReportEmailOnCaseClosedListener;
use App\Domains\PatientPortal\Listeners\SendActivationMessageListener;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Policies\AccountActivationTokenPolicy;
use App\Domains\Patients\Events\PatientAppointmentRemindersChanged;
use App\Domains\Patients\Events\PatientLinkedToExistingTherapist;
use App\Domains\Patients\Events\PatientTherapistCountIncreased;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Policies\PatientPolicy;
use App\Domains\PublicIntake\Submissions\Models\ContactSubmission;
use App\Domains\PublicIntake\Submissions\Policies\ContactSubmissionPolicy;
use App\Domains\PublicIntake\TherapistLeads\Listeners\LinkTherapistLeadOnTherapistCreatedListener;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Policies\TherapistLeadPolicy;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Policies\WorkoutSessionPolicy;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Policies\AdminSettingPolicy;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Policies\FileUsagePolicy;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Events\PaymentAmountUpdated;
use App\Domains\Subscriptions\Events\SubscriptionPlanCreated;
use App\Domains\Subscriptions\Events\SubscriptionPlanDeleted;
use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Events\TherapistPlanChanged;
use App\Domains\Subscriptions\Gateways\DemoSubscriptionPaymentGateway;
use App\Domains\Subscriptions\History\EndDateHistoryObserver;
use App\Domains\Subscriptions\Interface\Gateways\ISubscriptionPaymentGateway;
use App\Domains\Subscriptions\Listeners\BustAdminBillingCacheListener;
use App\Domains\Subscriptions\Listeners\BustPlanFeaturesCacheListener;
use App\Domains\Subscriptions\Listeners\QueuePlanTherapistsChangedOnAutomationEditListener;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Policies\AddonCatalogPolicy;
use App\Domains\Subscriptions\Policies\PaymentPolicy;
use App\Domains\Subscriptions\Policies\SubscriptionPlanPolicy;
use App\Domains\Subscriptions\Policies\SubscriptionPolicy;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Policies\TemplatePolicy;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Events\TherapistReminderTimingChanged;
use App\Domains\Therapists\Events\TherapistTimezoneChanged;
use App\Domains\Therapists\Listeners\NotifyPatientLimitAfterCountIncreaseListener;
use App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Policies\QuotaLimitPolicy;
use App\Domains\Therapists\Policies\TherapistLocationPolicy;
use App\Domains\Therapists\Policies\TherapistProfilePolicy;
use App\Domains\Users\Events\AdminUserCreated;
use App\Domains\Users\Events\AdminUserUpdated;
use App\Domains\Users\Models\User;
use App\Domains\Users\Observers\UserObserver;
use App\Domains\Users\Policies\UserPolicy;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ActivityPresenterRegistry::class);
        $this->app->singleton(ActivityEntityResolverRegistry::class);

        // Scoped: its report-once memo resets per request / queued job.
        $this->app->scoped(AppointmentClock::class);

        $this->app->bind(
            ISubscriptionPaymentGateway::class,
            DemoSubscriptionPaymentGateway::class,
        );

        // Singleton so a test's FakeRenderer keeps the calls it recorded.
        $this->app->singleton(
            IRenderer::class,
            fn ($app) => config('renderer.fake')
                ? new FakeRenderer
                : $app->make(HttpRenderer::class),
        );

        $this->app->bind(
            ITurnstileService::class,
            function ($app) {
                if ($app->environment('testing')) {
                    return new class implements ITurnstileService
                    {
                        public function verify(string $token, ?string $remoteIp = null): TurnstileVerificationResult
                        {
                            return new TurnstileVerificationResult(
                                success: trim($token) !== '',
                            );
                        }
                    };
                }

                return new TurnstileService;
            },
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        app(AssertProductionInfraConfiguration::class)($this->app);

        // A lazy loaded relation (an N+1 query in a list) throws in local and in tests, so it is
        // caught before it ships. Production only loads lazily, never throws.
        Model::preventLazyLoading(! $this->app->isProduction());

        TherapistProfile::observe(
            EndDateHistoryObserver::class,
        );
        User::observe(
            UserObserver::class,
        );

        Gate::policy(
            SubscriptionPlan::class,
            SubscriptionPlanPolicy::class,
        );

        Gate::policy(
            Subscription::class,
            SubscriptionPolicy::class,
        );

        Gate::policy(
            Payment::class,
            PaymentPolicy::class,
        );

        Gate::policy(
            AddonCatalog::class,
            AddonCatalogPolicy::class,
        );

        Gate::policy(
            AdminSetting::class,
            AdminSettingPolicy::class,
        );

        Gate::policy(
            AuditLog::class,
            AuditLogPolicy::class,
        );
        Gate::policy(
            SystemError::class,
            SystemErrorPolicy::class,
        );
        Gate::policy(
            CaseAgentBrief::class,
            CaseAgentBriefPolicy::class,
        );
        Gate::policy(
            CaseAgentBriefRequest::class,
            CaseAgentBriefRequestPolicy::class,
        );
        Gate::policy(
            CaseAgentBriefLimit::class,
            CaseAgentBriefLimitPolicy::class,
        );

        Gate::policy(
            ContactSubmission::class,
            ContactSubmissionPolicy::class,
        );

        Gate::policy(
            OutboundMessage::class,
            OutboundMessagePolicy::class,
        );

        Gate::policy(
            TherapistLead::class,
            TherapistLeadPolicy::class,
        );

        Gate::policy(
            CompanyExpense::class,
            CompanyExpensePolicy::class,
        );

        Gate::policy(
            ExpenseCategory::class,
            ExpenseCategoryPolicy::class,
        );

        Gate::policy(
            Exercise::class,
            ExercisePolicy::class,
        );

        Gate::policy(
            Patient::class,
            PatientPolicy::class,
        );

        Gate::policy(
            Injury::class,
            InjuryPolicy::class,
        );

        Gate::policy(
            WorkoutSession::class,
            WorkoutSessionPolicy::class,
        );

        Gate::policy(
            AppointmentSchedule::class,
            AppointmentPolicy::class,
        );

        Gate::policy(
            TherapistProfile::class,
            TherapistProfilePolicy::class,
        );

        Gate::policy(
            QuotaLimit::class,
            QuotaLimitPolicy::class,
        );

        Gate::policy(
            TherapistLocation::class,
            TherapistLocationPolicy::class,
        );

        Gate::policy(
            Transaction::class,
            TransactionPolicy::class,
        );

        Gate::policy(
            TransactionCategory::class,
            TransactionCategoryPolicy::class,
        );

        Gate::policy(
            Template::class,
            TemplatePolicy::class,
        );

        Gate::policy(
            User::class,
            UserPolicy::class,
        );

        Gate::policy(
            Notification::class,
            NotificationPolicy::class,
        );

        Gate::policy(
            FileUsage::class,
            FileUsagePolicy::class,
        );

        Gate::policy(
            PhysioExportRequest::class,
            PhysioExportRequestPolicy::class,
        );

        Gate::policy(
            PatientExportRequest::class,
            PatientExportRequestPolicy::class,
        );

        Gate::policy(
            AdminExportRequest::class,
            AdminExportRequestPolicy::class,
        );

        Gate::policy(
            TherapistExportRequest::class,
            TherapistExportRequestPolicy::class,
        );

        Gate::policy(
            AccountActivationToken::class,
            AccountActivationTokenPolicy::class,
        );

        Gate::policy(
            AppointmentReminderMessage::class,
            AppointmentReminderMessagePolicy::class,
        );

        // Non-model domain abilities (Phase 6) — no empty Policies/ folders.
        Gate::define(
            'downloadDatabaseBackup',
            static fn (User $user): bool => $user->isAdmin(),
        );
        Gate::define(
            'runCatalogSeeder',
            static fn (User $user): bool => $user->isAdmin(),
        );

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
        Event::listen(TherapistAccountCreated::class, LinkTherapistLeadOnTherapistCreatedListener::class);

        Event::listen(PatientTherapistCountIncreased::class, NotifyPatientLimitAfterCountIncreaseListener::class);
        Event::listen(PatientLinkedToExistingTherapist::class, NotifyPatientTherapistLinkedListener::class);
        Event::listen(CaseClosedWithReport::class, QueueCaseReportEmailOnCaseClosedListener::class);
        Event::listen(TherapistReminderTimingChanged::class, RearmUpcomingRemindersOnTimingChangedListener::class);
        Event::listen(TherapistTimezoneChanged::class, RearmUpcomingRemindersOnTimezoneChangedListener::class);
        Event::listen(PatientAppointmentRemindersChanged::class, ApplyPatientReminderPreferenceListener::class);
        Event::listen(WhatsAppMessageFailed::class, RecordFailedReminderDeliveryListener::class);
        Event::listen(TherapistPlanChanged::class, ReconcileRemindersOnPlanChangedListener::class);
        Event::listen(WhatsAppTemplateAccepted::class, RecordReminderMessageAcceptedListener::class);
        Event::listen(WhatsAppTemplateRefused::class, RecordReminderMessageRefusedListener::class);
        Event::listen(WhatsAppStatusReceived::class, ApplyReminderMessageStatusListener::class);
        Event::listen(WhatsAppSendDropped::class, RecordDroppedWhatsAppSendListener::class);
        Event::listen(WhatsAppButtonReplied::class, RecordReminderButtonReplyListener::class);

        Event::listen(DiagnosingHealth::class, CheckDependencyHealth::class);
        Event::listen(DiagnosingHealth::class, CheckRendererHealth::class);

        Event::listen(Login::class, UpdateLastLoginAt::class);
        Event::listen(Login::class, IndexAuthenticatedSessionForRevocationListener::class);
        Event::listen(Failed::class, [RecordLoginAuditLogs::class, 'handleLoginFailed']);
        Event::listen(LoginAccountLocked::class, [RecordLoginAuditLogs::class, 'handleAccountLocked']);
        Event::listen(LoginAccountBlocked::class, [RecordLoginAuditLogs::class, 'handleAccountBlocked']);

        // Map and contact buttons of WhatsApp appointment messages (/map/{code}, /contact/{code}).
        RateLimiter::for(
            'appointment-links',
            function (Request $request): Limit {
                return Limit::perMinute((int) config('appointment_links.per_minute'))->by((string) $request->ip());
            },
        );

        // Meta WhatsApp webhook. Meta sends in bursts; generous, but not unbounded.
        RateLimiter::for(
            'meta-webhook',
            function (Request $request): Limit {
                return Limit::perMinute(600)->by((string) $request->ip());
            },
        );

        // Patient portal PDF view/download routes (routes/panels.php).
        // 10/min/user — every view or download is a Chromium render in the renderer service.
        RateLimiter::for(
            'pdf-exports',
            function (Request $request): Limit {
                $key = (string) ($request->user()?->getAuthIdentifier() ?: $request->ip());

                return Limit::perMinute(10)->by($key);
            },
        );

        // React SPA JSON API (routes/api.php).
        RateLimiter::for(
            'api',
            function (Request $request): Limit {
                $max = max(1, (int) config('theralink.rate_limits.api_per_minute', 300));
                $key = (string) ($request->user()?->getAuthIdentifier() ?: $request->ip());

                return Limit::perMinute($max)->by($key);
            },
        );

        Event::listen(
            Logout::class,
            function (Logout $event): void {
                if (! $event->user instanceof User) {
                    return;
                }

                app(RevokeUserSessionsAction::class)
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
