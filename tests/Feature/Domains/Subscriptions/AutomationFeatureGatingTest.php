<?php

declare(strict_types=1);

use App\Console\Commands\SendMonthlyNeglectedCasesReportCommand;
use App\Console\Commands\SendSubscriptionExpiryWhatsAppCommand;
use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Domains\Appointments\Actions\QueueFixedTimeAppointmentRemindersAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\AppointmentReminderClaimToken;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\DTO\SubscribeTherapistPlanData;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Events\TherapistPlanChanged;
use App\Domains\Subscriptions\Jobs\DispatchTherapistPlanChangedForPlanJob;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Services\TherapistSelfSubscriptionService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentIntentStatus;
use App\Domains\Subscriptions\Whish\Enums\WhishPaymentPurpose;
use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use App\Domains\Subscriptions\Whish\Services\WhishSubscriptionFulfillmentService;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/../Appointments/Support/AppointmentReminderTestHelpers.php';

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
    config([
        'app.timezone' => 'Asia/Beirut',
    ]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * @return array{User, TherapistProfile}
 */
function gatingTherapistWithPlan(array $features): array
{
    $user = User::factory()->therapist()->create([
        'first_name' => 'Plan',
        'middle_name' => null,
        'last_name' => 'Therapist',
    ]);
    assignTherapistPlanFeatures($user, $features);
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return [$user, $profile];
}

function gatingPatient(User $therapist): \App\Domains\Patients\Models\Patient
{
    $user = User::factory()->patient()->create([
        'first_name' => 'Rana',
        'middle_name' => null,
        'last_name' => 'Saleh',
        'phone' => '+96170111111',
    ]);

    return \App\Domains\Patients\Models\Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->id,
    ]);
}

function gatingCreateData(User $therapist, \App\Domains\Patients\Models\Patient $patient): CreateAppointmentData
{
    return new CreateAppointmentData(
        therapistId: (int) $therapist->id,
        patientId: $patient->id,
        guestPatientName: null,
        date: '2026-07-24',
        time: '14:30:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Clinic,
    );
}

describe('appointment reminder arming', function (): void {
    beforeEach(function (): void {
        Queue::fake();
    });

    it('does not dispatch reminders for Starter-plan therapists on create', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $patient = gatingPatient($therapist);

        $appointment = app(AppointmentService::class)->create(
            gatingCreateData($therapist, $patient),
        );

        expect($appointment->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
        expect(AuditLog::query()->where('action', 'reminder.skipped_feature_gate')->count())->toBe(1);
    });

    it('dispatches reminders for Basic-plan therapists on create', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = gatingPatient($therapist);

        $appointment = app(AppointmentService::class)->create(
            gatingCreateData($therapist, $patient),
        );

        expect($appointment->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class);
    });

    it('does not re-arm reminders for Starter-plan therapists after reschedule', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $patient = gatingPatient($therapist);
        $appointment = AppointmentSchedule::factory()->create([
            'therapist_id' => $therapist->id,
            'patient_id' => $patient->id,
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'status' => AppointmentStatus::Scheduled->value,
            'reminder_job_id' => (string) Str::uuid(),
            'reminder_sent_at' => now()->subDay(),
        ]);

        app(AppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-26',
            time: '16:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: 'Moved',
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('re-arms reminders for Basic-plan therapists after reschedule', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = gatingPatient($therapist);
        $appointment = AppointmentSchedule::factory()->create([
            'therapist_id' => $therapist->id,
            'patient_id' => $patient->id,
            'date' => '2026-07-25',
            'time' => '14:30:00',
            'status' => AppointmentStatus::Scheduled->value,
            'reminder_job_id' => (string) Str::uuid(),
            'reminder_sent_at' => now()->subDay(),
        ]);

        app(AppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $appointment->id,
            date: '2026-07-26',
            time: '16:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: 'Moved',
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        Queue::assertPushed(SendAppointmentReminderJob::class);
    });

    it('does not re-arm reminders for Starter-plan therapists after restore', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $patient = gatingPatient($therapist);
        $appointment = AppointmentSchedule::factory()->create([
            'therapist_id' => $therapist->id,
            'patient_id' => $patient->id,
            'date' => '2026-08-01',
            'time' => '14:30:00',
            'status' => AppointmentStatus::Cancelled->value,
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);

        app(AppointmentService::class)->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('re-arms reminders for Basic-plan therapists after restore', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = gatingPatient($therapist);
        $appointment = AppointmentSchedule::factory()->create([
            'therapist_id' => $therapist->id,
            'patient_id' => $patient->id,
            'date' => '2026-08-01',
            'time' => '14:30:00',
            'status' => AppointmentStatus::Cancelled->value,
            'reminder_job_id' => null,
            'reminder_sent_at' => null,
        ]);

        app(AppointmentService::class)->revertToScheduled($appointment->id, $therapist->id);

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class);
    });
});

describe('subscription expiry WhatsApp batch', function (): void {
    it('excludes Starter-plan therapists and includes Basic-plan therapists in the expiry window', function (): void {
        $starterUser = User::factory()->therapist()->create(['phone' => '+96170111111']);
        assignTherapistStarterPlan($starterUser);
        TherapistProfile::factory()->physicalTherapist()->for($starterUser)->create([
            'subscription_ends_at' => now()->addHours(23),
        ]);

        $basicUser = User::factory()->therapist()->create(['phone' => '+96170222222']);
        assignTherapistBasicAutomationPlan($basicUser);
        $basicProfile = TherapistProfile::factory()->physicalTherapist()->for($basicUser)->create([
            'subscription_ends_at' => now()->addHours(23)->addMinutes(15),
        ]);

        $sent = [];
        $this->app->instance(IMessageChannel::class, new class($sent) implements IMessageChannel
        {
            public function __construct(private array &$sent) {}

            public function send(\App\Domains\Automation\DTO\MessageData $data): void
            {
                $this->sent[] = $data;
            }
        });

        $this->artisan(SendSubscriptionExpiryWhatsAppCommand::class)->assertSuccessful();

        expect($sent)->toHaveCount(1)
            ->and($sent[0]->to)->toBe('+96170222222')
            ->and(SubscriptionExpiryWhatsAppDelivery::query()->count())->toBe(1)
            ->and((int) SubscriptionExpiryWhatsAppDelivery::query()->value('therapist_profile_id'))
            ->toBe((int) $basicProfile->id);
    });
});

describe('monthly neglected-cases report batch', function (): void {
    it('excludes Starter-plan therapists and includes Basic-plan therapists with qualifying cases', function (): void {
        Mail::fake();

        $starterProfile = TherapistProfile::factory()->create();
        assignTherapistStarterPlan($starterProfile->user);
        $starterProfile->user->update(['email' => 'starter@example.test']);
        $starterCase = Injury::factory()->forPatient(makePatient((int) $starterProfile->user_id))->create([
            'status' => 'on_hold',
        ]);
        WorkoutSession::factory()->create([
            'injury_id' => $starterCase->id,
            'therapist_id' => $starterProfile->user_id,
            'session_date' => '2026-05-27',
        ]);

        $basicProfile = TherapistProfile::factory()->create();
        assignTherapistBasicAutomationPlan($basicProfile->user);
        $basicProfile->user->update(['email' => 'basic@example.test']);
        $basicCase = Injury::factory()->forPatient(makePatient((int) $basicProfile->user_id))->create([
            'status' => 'on_hold',
        ]);
        WorkoutSession::factory()->create([
            'injury_id' => $basicCase->id,
            'therapist_id' => $basicProfile->user_id,
            'session_date' => '2026-05-27',
        ]);

        $this->artisan(SendMonthlyNeglectedCasesReportCommand::class)->assertSuccessful();

        Mail::assertSent(MonthlyNeglectedCasesReportMail::class, 1);
        Mail::assertSent(MonthlyNeglectedCasesReportMail::class, fn (MonthlyNeglectedCasesReportMail $mail): bool => $mail->hasTo('basic@example.test'));
    });
});

describe('OTP and activation paths remain ungated', function (): void {
    it('still dispatches password reset OTP for a Starter-plan therapist', function (): void {
        $therapist = User::factory()->therapist()->create([
            'email' => null,
            'phone' => '+96170333333',
            'account_claimed_at' => now(),
        ]);
        assignTherapistStarterPlan($therapist);

        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

        (new DispatchPasswordResetOtpJob((int) $therapist->id, '123456', 'whatsapp', '+96170333333'))
            ->handle(app(IMessageChannel::class), app(\App\Core\Audit\Services\AuditLogService::class));
    });

    it('still sends manual patient activation for a Starter-plan therapist', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        assignTherapistStarterPlan($therapistUser);
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $dispatcher = $this->mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('sendActivationMessage')->once()->andReturnTrue();

        $patient = app(PatientService::class)->createForTherapist(
            new CreatePatientData(
                therapistUserId: (int) $therapistUser->id,
                firstName: 'Test',
                middleName: null,
                lastName: 'Patient',
                dateOfBirth: '1990-01-01',
                gender: 'male',
                phone: '+96170444444',
                email: null,
            ),
            (int) $profile->user_id,
        );

        app(AccountActivationService::class)->sendPatientActivationData(new SendPatientActivationData(
            patientId: (int) $patient->id,
            phone: '+96170444444',
            actorUserId: (int) $therapistUser->id,
        ));

        $dispatcher->mockery_verify();
    });

    it('still sends therapist activation for a Starter-plan therapist account', function (): void {
        $therapistUser = User::factory()->therapist()->create(['phone' => '+96170555555']);
        assignTherapistStarterPlan($therapistUser);

        $this->mock(IMessageChannel::class)->shouldReceive('send')->once();

        app(SendTherapistActivationMessageListener::class)
            ->handle(new TherapistAccountCreated($therapistUser));
    });
});

/**
 * A plan a therapist can be moved to through every write path: active, paid, both periods.
 */
function planChangeCatalogPlan(array $features): SubscriptionPlan
{
    return SubscriptionPlan::factory()->create([
        'features' => $features,
        'price' => 15,
        'is_active' => true,
        'is_free_trial' => false,
        'has_1_month' => true,
        'has_12_month' => true,
        'max_patients' => 1000,
        'max_storage_mb' => 10240,
    ]);
}

function planChangeAssign(User $therapist, SubscriptionPlan $plan): void
{
    app(TherapistSubscriptionAssignmentService::class)->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $therapist->therapistProfile()->firstOrFail()->id,
        therapistUserId: (int) $therapist->id,
        planId: (int) $plan->id,
        durationMonths: 1,
        discountId: null,
    ));
}

/**
 * Moves the therapist to $plan through one of the plan write paths.
 */
function planChangeThrough(string $path, User $therapist, SubscriptionPlan $plan): void
{
    $profile = $therapist->therapistProfile()->firstOrFail();

    match ($path) {
        'admin assign' => planChangeAssign($therapist, $plan),
        'admin edit' => app(UpdateTherapistAction::class)->execute((int) $profile->id, new UpdateTherapistDTO(planId: (int) $plan->id)),
        'self-service demo payment' => app(TherapistSelfSubscriptionService::class)->subscribeViaDemoPayment(new SubscribeTherapistPlanData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $therapist->id,
            planId: (int) $plan->id,
            durationMonths: 1,
        )),
        'whish checkout' => app(WhishSubscriptionFulfillmentService::class)->fulfillSubscriptionIntent(WhishPaymentIntent::query()->create([
            'external_id' => 'tl_sub_'.Str::lower(Str::random(10)),
            'purpose' => WhishPaymentPurpose::Subscription,
            'amount' => 15.0,
            'currency' => 'USD',
            'status' => WhishPaymentIntentStatus::Pending,
            'collect_url' => 'https://whish.money/pay/x',
            'initiated_by_user_id' => $therapist->id,
            'context' => [
                'therapist_profile_id' => (int) $profile->id,
                'therapist_user_id' => (int) $therapist->id,
                'plan_id' => (int) $plan->id,
                'duration_months' => 1,
            ],
            'event_log' => [],
        ])),
    };
}

function planChangeAppointment(User $therapist, \App\Domains\Patients\Models\Patient $patient, array $overrides = []): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create(array_merge([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => '2026-07-25',
        'time' => '14:30:00',
        'timezone' => 'Asia/Beirut',
        'location_type' => AppointmentLocationType::Clinic->value,
        'status' => AppointmentStatus::Scheduled->value,
    ], $overrides));
}

/**
 * An open log row for $jobId, as a send the budget deferred leaves it.
 */
function planChangeOpenMessage(AppointmentSchedule $appointment, string $jobId): AppointmentReminderMessage
{
    return AppointmentReminderMessage::query()->create([
        'correlation_id' => (string) Str::uuid(),
        'source' => AppointmentReminderMessage::SOURCE_LIVE,
        'appointment_schedule_id' => $appointment->id,
        'therapist_id' => $appointment->therapist_id,
        'job_id' => $jobId,
        'template' => 'appointment_reminder',
        'status' => ReminderMessageStatus::Delayed,
        'attempts' => 1,
        'deferrals' => 1,
        'occurred_at' => now(),
        'queued_at' => now(),
    ]);
}

function planChangedFor(User $therapist): int
{
    return Event::dispatched(TherapistPlanChanged::class, fn (TherapistPlanChanged $event): bool => $event->therapistUserId === (int) $therapist->id)->count();
}

function planChangeArmedAudits(string $trigger): int
{
    return AuditLog::query()->where('action', 'reminder.armed')->where('new_values->trigger', $trigger)->count();
}

describe('plan changes after reminders were armed', function (): void {
    beforeEach(function (): void {
        // Only the reminder jobs are held; every other queued job runs, as in production.
        Queue::fake([SendAppointmentReminderJob::class]);
        $this->channel = reminderBindRecordingChannel();
    });

    it('sends nothing when the job runs after a downgrade to Starter, and closes only an already open row', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = gatingPatient($therapist);
        $deferred = app(AppointmentService::class)->create(gatingCreateData($therapist, $patient));
        $plain = app(AppointmentService::class)->create(gatingCreateData($therapist, $patient));
        $deferredJobId = (string) $deferred->reminder_job_id;
        $plainJobId = (string) $plain->reminder_job_id;
        $open = planChangeOpenMessage($deferred, $deferredJobId);

        // A downgrade the reconcile has not seen yet: the jobs are still armed when they wake.
        Subscription::factory()->create([
            'therapist_id' => $therapist->id,
            'plan_id' => planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::starterFeatures())->id,
        ]);

        app(AppointmentReminderService::class)->send($deferred->id, $deferredJobId, 1, true);
        app(AppointmentReminderService::class)->send($plain->id, $plainJobId, 1);

        $open->refresh();
        $gateAudits = AuditLog::query()->where('action', 'reminder.skipped_feature_gate')->where('new_values->trigger', 'send')->get();

        expect($this->channel->messages)->toBeEmpty()
            ->and($deferred->fresh()->reminder_job_id)->toBeNull()
            ->and($plain->fresh()->reminder_job_id)->toBeNull()
            ->and($deferred->fresh()->reminder_sent_at)->toBeNull()
            ->and($open->status)->toBe(ReminderMessageStatus::NotSent)
            ->and($open->closed_reason)->toBe('plan_no_reminders')
            ->and(AppointmentReminderMessage::query()->count())->toBe(1)
            ->and($gateAudits)->toHaveCount(2)
            ->and((int) $gateAudits[0]->new_values['therapist_id'])->toBe((int) $therapist->id);
    });

    it('arms an appointment created on Starter exactly once after an upgrade', function (string $path): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $patient = gatingPatient($therapist);
        $appointment = app(AppointmentService::class)->create(gatingCreateData($therapist, $patient));

        expect($appointment->reminder_job_id)->toBeNull();

        planChangeThrough($path, $therapist, planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures()));

        $jobId = $appointment->fresh()->reminder_job_id;

        // Running the reconcile again must not arm a second job.
        Event::dispatch(new TherapistPlanChanged((int) $therapist->id));

        expect($jobId)->not->toBeNull()
            ->and($appointment->fresh()->reminder_job_id)->toBe($jobId)
            ->and(planChangeArmedAudits('plan_change'))->toBe(1)
            ->and(AuditLog::query()->where('action', 'reminder.plan_change_rearmed')->sole()->new_values['reminders_rearmed'])->toBe(1);
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    })->with(['admin assign', 'admin edit', 'self-service demo payment', 'whish checkout']);

    it('arms once when one admin edit changes the plan and lifts a hard lockout', function (): void {
        [$therapist, $profile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $profile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
        $patient = gatingPatient($therapist);
        $appointment = planChangeAppointment($therapist, $patient);
        $basic = planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

        app(UpdateTherapistAction::class)->execute((int) $profile->id, new UpdateTherapistDTO(planId: (int) $basic->id, durationMonths: 1));

        expect($profile->fresh()->subscription_ends_at->isFuture())->toBeTrue()
            ->and($appointment->fresh()->reminder_job_id)->not->toBeNull()
            ->and(planChangeArmedAudits('plan_change'))->toBe(1)
            ->and(AuditLog::query()->where('action', 'reminder.plan_change_rearmed')->sole()->new_values['reminders_rearmed'])->toBe(1)
            ->and(AuditLog::query()->where('action', 'reminder.plan_change_cancelled')->count())->toBe(0);
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    });

    it('arms once when an admin edit only extends a hard-locked therapist', function (): void {
        [$therapist, $profile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $profile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
        $patient = gatingPatient($therapist);
        $appointment = planChangeAppointment($therapist, $patient);

        app(UpdateTherapistAction::class)->execute((int) $profile->id, new UpdateTherapistDTO(durationMonths: 1));

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull()
            ->and(planChangeArmedAudits('plan_change'))->toBe(1)
            ->and(AuditLog::query()->where('action', 'reminder.plan_change_rearmed')->sole()->new_values['reminders_rearmed'])->toBe(1);
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    });

    it('arms once when admin-added days lift a hard lockout', function (): void {
        [$therapist, $profile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $profile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
        $appointment = planChangeAppointment($therapist, gatingPatient($therapist));

        app(TherapistSubscriptionAssignmentService::class)->assignManualDays(new AssignManualDaysSubscriptionData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $therapist->id,
            days: 30,
        ));

        expect($appointment->fresh()->reminder_job_id)->not->toBeNull()
            ->and(planChangeArmedAudits('plan_change'))->toBe(1);
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    });

    it('never re-sends or double-arms across a downgrade and upgrade cycle', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = gatingPatient($therapist);
        $sentAt = now()->subHour();
        $sent = planChangeAppointment($therapist, $patient, ['reminder_sent_at' => $sentAt]);
        $armed = app(AppointmentService::class)->create(gatingCreateData($therapist, $patient));
        $armedJobId = (string) $armed->reminder_job_id;
        $basicPlan = planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

        // Upgrade to another plan with reminders: the armed job is kept, nothing new is queued.
        planChangeAssign($therapist, $basicPlan);

        expect($armed->fresh()->reminder_job_id)->toBe($armedJobId);
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);

        planChangeAssign($therapist, planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::starterFeatures()));
        planChangeAssign($therapist, $basicPlan);

        expect($sent->fresh()->reminder_job_id)->toBeNull()
            ->and($sent->fresh()->reminder_sent_at?->toIso8601String())->toBe($sentAt->toIso8601String())
            ->and($armed->fresh()->reminder_job_id)->not->toBeNull()
            ->and($armed->fresh()->reminder_job_id)->not->toBe($armedJobId)
            ->and($this->channel->messages)->toBeEmpty();
        // One job at create, one after the cycle (the first one's token no longer matches); none for the sent row.
        Queue::assertPushed(SendAppointmentReminderJob::class, 2);
        Queue::assertNotPushed(SendAppointmentReminderJob::class, fn (SendAppointmentReminderJob $job): bool => $job->appointmentId === $sent->id);
    });

    it('leaves fixed-time therapists to the daily batch after an upgrade', function (): void {
        [$therapist, $profile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $profile->forceFill(['reminder_mode' => ReminderMode::FixedTime, 'reminder_time' => '09:00:00'])->save();
        $patient = gatingPatient($therapist);
        $appointment = planChangeAppointment($therapist, $patient, ['date' => '2026-07-24', 'time' => '08:00:00']);

        planChangeAssign($therapist, planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures()));

        expect($appointment->fresh()->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);

        Carbon::setTestNow(Carbon::create(2026, 7, 23, 9, 0, 0, 'Asia/Beirut'));
        $summary = app(QueueFixedTimeAppointmentRemindersAction::class)->execute();

        expect($summary['queued'])->toBe(1)
            ->and($appointment->fresh()->reminder_job_id)->not->toBeNull();
        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    });

    it('still sends inside the post-expiry grace and stops once hard-locked', function (): void {
        [$therapist, $profile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = gatingPatient($therapist);
        $graceJobId = (string) Str::uuid();
        $grace = planChangeAppointment($therapist, $patient, ['reminder_job_id' => $graceJobId]);

        $profile->forceFill(['subscription_ends_at' => now()->subDays(2)])->save();
        app(AppointmentReminderService::class)->send($grace->id, $graceJobId, 1);

        expect($this->channel->messages)->toHaveCount(1)
            ->and($grace->fresh()->reminder_sent_at)->not->toBeNull();

        $lockedJobId = (string) Str::uuid();
        $locked = planChangeAppointment($therapist, $patient, ['date' => '2026-07-26', 'reminder_job_id' => $lockedJobId]);
        $profile->forceFill(['subscription_ends_at' => now()->subDays(4)])->save();
        $rowsBefore = AppointmentReminderMessage::query()->count();

        app(AppointmentReminderService::class)->send($locked->id, $lockedJobId, 1);

        $lockout = AuditLog::query()->where('action', 'reminder.skipped_subscription_lockout')->sole();

        expect($this->channel->messages)->toHaveCount(1)
            ->and($locked->fresh()->reminder_job_id)->toBeNull()
            ->and($locked->fresh()->reminder_sent_at)->toBeNull()
            ->and($lockout->new_values['trigger'])->toBe('send')
            ->and(AppointmentReminderMessage::query()->count())->toBe($rowsBefore);
    });

    it('cancels armed unsent reminders on a downgrade and leaves a claimed in-flight row alone', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = gatingPatient($therapist);
        $armedJobId = (string) Str::uuid();
        $armed = planChangeAppointment($therapist, $patient, ['reminder_job_id' => $armedJobId]);
        $open = planChangeOpenMessage($armed, $armedJobId);
        $claim = AppointmentReminderClaimToken::mint();
        $claimed = planChangeAppointment($therapist, $patient, ['date' => '2026-07-26', 'reminder_job_id' => $claim]);
        $sent = planChangeAppointment($therapist, $patient, ['date' => '2026-07-27', 'reminder_sent_at' => now()->subHour()]);
        $pastJobId = (string) Str::uuid();
        $past = planChangeAppointment($therapist, $patient, ['date' => '2026-07-21', 'reminder_job_id' => $pastJobId]);

        planChangeAssign($therapist, planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::starterFeatures()));

        $open->refresh();
        $audit = AuditLog::query()->where('action', 'reminder.plan_change_cancelled')->sole();

        expect($armed->fresh()->reminder_job_id)->toBeNull()
            ->and($claimed->fresh()->reminder_job_id)->toBe($claim)
            ->and($sent->fresh()->reminder_sent_at)->not->toBeNull()
            ->and($past->fresh()->reminder_job_id)->toBe($pastJobId)
            ->and(AppointmentSchedule::query()->count())->toBe(4)
            ->and($open->status)->toBe(ReminderMessageStatus::NotSent)
            ->and($open->closed_reason)->toBe('plan_no_reminders')
            ->and($audit->new_values['reminders_cancelled'])->toBe(1)
            ->and($audit->new_values['trigger'])->toBe('plan_change');
    });

    it('reconciles every therapist on a plan when its automation is edited, through the queued job', function (): void {
        $plan = planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $onPlan = [];

        foreach (range(1, 2) as $ignored) {
            $therapist = User::factory()->therapist()->create();
            TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
            Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);
            $onPlan[] = planChangeAppointment($therapist, makePatient((int) $therapist->id));
        }

        [$elsewhere] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $untouched = planChangeAppointment($elsewhere, makePatient((int) $elsewhere->id));

        // Warm the features cache with the old grant: the reconcile must not read it.
        expect(app(FeatureAccessService::class)->hasAutomation((int) $onPlan[0]->therapist_id))->toBeFalse();

        $edit = static fn (array $features): SubscriptionPlan => app(SubscriptionPlanService::class)->updatePlan(
            (int) $plan->id,
            UpdateSubscriptionPlanDTO::fromArray([...$plan->only(['name', 'price', 'max_patients', 'max_storage_mb', 'desc', 'is_active', 'has_1_month', 'has_12_month']), 'features' => $features]),
        );

        $edit([...SubscriptionPlanFeatureCatalog::starterFeatures(), 'automation_enabled' => true]);

        expect($onPlan[0]->fresh()->reminder_job_id)->not->toBeNull()
            ->and($onPlan[1]->fresh()->reminder_job_id)->not->toBeNull()
            ->and($untouched->fresh()->reminder_job_id)->toBeNull();

        $edit(SubscriptionPlanFeatureCatalog::starterFeatures());

        expect($onPlan[0]->fresh()->reminder_job_id)->toBeNull()
            ->and($onPlan[1]->fresh()->reminder_job_id)->toBeNull()
            ->and(AuditLog::query()->where('action', 'reminder.plan_change_cancelled')->count())->toBe(2);
    });

    it('queues the reconcile only when a plan edit changes automation', function (): void {
        Bus::fake([DispatchTherapistPlanChangedForPlanJob::class]);
        $plan = planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $fields = $plan->only(['price', 'max_patients', 'max_storage_mb', 'desc', 'is_active', 'has_1_month', 'has_12_month']);

        app(SubscriptionPlanService::class)->updatePlan((int) $plan->id, UpdateSubscriptionPlanDTO::fromArray([
            ...$fields,
            'name' => 'Renamed Basic',
            'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
        ]));
        app(SubscriptionPlanService::class)->updatePlan((int) $plan->id, UpdateSubscriptionPlanDTO::fromArray([
            ...$fields,
            'name' => 'Renamed Basic Again',
        ]));

        Bus::assertNotDispatched(DispatchTherapistPlanChangedForPlanJob::class);

        app(SubscriptionPlanService::class)->updatePlan((int) $plan->id, UpdateSubscriptionPlanDTO::fromArray([
            ...$fields,
            'name' => 'Renamed Basic Again',
            'features' => [...SubscriptionPlanFeatureCatalog::basicFeatures(), 'automation_enabled' => false],
        ]));

        Bus::assertDispatched(DispatchTherapistPlanChangedForPlanJob::class, fn (DispatchTherapistPlanChangedForPlanJob $job): bool => $job->subscriptionPlanId === (int) $plan->id);
    });

    it('still applies a Meta delivered and read status to a reminder of a therapist now on Starter', function (): void {
        config([
            'services.meta_whatsapp.access_token' => 'test-token',
            'services.meta_whatsapp.phone_number_id' => '1448175831706017',
            'services.meta_whatsapp.app_secret' => 'app-secret',
        ]);
        Cache::flush();
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $message = AppointmentReminderMessage::query()->create([
            'correlation_id' => (string) Str::uuid(),
            'source' => AppointmentReminderMessage::SOURCE_LIVE,
            'therapist_id' => $therapist->id,
            'template' => 'appointment_reminder',
            'wamid' => 'wamid.STARTER',
            'status' => ReminderMessageStatus::Sent,
            'occurred_at' => now(),
            'queued_at' => now(),
            'accepted_at' => now(),
        ]);
        planChangeAssign($therapist, planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::starterFeatures()));

        foreach (['delivered' => 1_790_000_009, 'read' => 1_790_000_600] as $status => $timestamp) {
            $body = (string) json_encode([
                'object' => 'whatsapp_business_account',
                'entry' => [['id' => '1847330349596877', 'changes' => [['field' => 'messages', 'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['phone_number_id' => '1448175831706017'],
                    'statuses' => [['id' => 'wamid.STARTER', 'status' => $status, 'timestamp' => (string) $timestamp, 'recipient_id' => '96170111111']],
                ]]]]],
            ]);

            $this->call('POST', '/webhooks/meta/whatsapp', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
            ], $body)->assertOk();
        }

        $message->refresh();

        expect($message->status)->toBe(ReminderMessageStatus::Read)
            ->and($message->delivered_at?->getTimestamp())->toBe(1_790_000_009)
            ->and($message->read_at?->getTimestamp())->toBe(1_790_000_600);
    });
});

describe('TherapistPlanChanged dispatch', function (): void {
    beforeEach(function (): void {
        Event::fake([TherapistPlanChanged::class]);
    });

    it('fires once from each plan write path that changes the plan', function (string $path): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());

        planChangeThrough($path, $therapist, planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures()));

        expect(planChangedFor($therapist))->toBe(1);
    })->with(['admin assign', 'admin edit', 'self-service demo payment', 'whish checkout']);

    it('fires when an admin creates a therapist with a plan', function (): void {
        $profile = app(CreateTherapistAction::class)->execute(new CreateTherapistDTO(
            firstName: 'Rami',
            middleName: null,
            lastName: 'Hassan',
            email: 'rami.plan@example.com',
            type: TherapistType::PhysicalTherapist,
            licenseNb: 'LIC-100',
            phone: '+96170001111',
            dateOfBirth: '1990-01-01',
            clinicAddress: 'Beirut clinic',
            planId: (int) planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures())->id,
            durationMonths: 1,
        ));

        expect(planChangedFor($profile->user))->toBe(1);
    });

    it('does not fire when an admin edit keeps the same plan', function (): void {
        [$therapist, $profile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $planId = (int) Subscription::query()->where('therapist_id', $therapist->id)->value('plan_id');

        app(UpdateTherapistAction::class)->execute((int) $profile->id, new UpdateTherapistDTO(planId: $planId));

        Event::assertNotDispatched(TherapistPlanChanged::class);
    });

    it('fires once for an admin edit that changes the plan and lifts a lockout', function (): void {
        [$therapist, $profile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $profile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
        $basic = planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

        app(UpdateTherapistAction::class)->execute((int) $profile->id, new UpdateTherapistDTO(planId: (int) $basic->id, durationMonths: 1));

        expect(planChangedFor($therapist))->toBe(1);
    });

    it('fires for an extension only when it lifts a hard lockout, and never for a profile-only edit', function (): void {
        [$active, $activeProfile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $activeProfile->forceFill(['subscription_ends_at' => now()->addDays(5)])->save();
        [$locked, $lockedProfile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $lockedProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();

        app(UpdateTherapistAction::class)->execute((int) $activeProfile->id, new UpdateTherapistDTO(licenseNb: 'LIC-200'));
        app(UpdateTherapistAction::class)->execute((int) $activeProfile->id, new UpdateTherapistDTO(durationMonths: 1));
        app(UpdateTherapistAction::class)->execute((int) $lockedProfile->id, new UpdateTherapistDTO(licenseNb: 'LIC-300'));

        expect(planChangedFor($active))->toBe(0)
            ->and(planChangedFor($locked))->toBe(0);

        app(UpdateTherapistAction::class)->execute((int) $lockedProfile->id, new UpdateTherapistDTO(durationMonths: 1));

        expect(planChangedFor($locked))->toBe(1);
    });

    it('fires for added days only when they lift a hard lockout', function (): void {
        [$active, $activeProfile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $activeProfile->forceFill(['subscription_ends_at' => now()->addDays(5)])->save();
        [$graced, $gracedProfile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $gracedProfile->forceFill(['subscription_ends_at' => now()->subDay()])->save();
        [$locked, $lockedProfile] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $lockedProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();

        foreach ([[$active, $activeProfile], [$graced, $gracedProfile], [$locked, $lockedProfile]] as [$user, $profile]) {
            app(TherapistSubscriptionAssignmentService::class)->assignManualDays(new AssignManualDaysSubscriptionData(
                therapistProfileId: (int) $profile->id,
                therapistUserId: (int) $user->id,
                days: 7,
            ));
        }

        expect(planChangedFor($active))->toBe(0)
            ->and(planChangedFor($graced))->toBe(0)
            ->and(planChangedFor($locked))->toBe(1);
    });

    it('waits for the commit and fires nothing when the transaction rolls back', function (string $path): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
        $plan = planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

        expect(fn () => DB::transaction(function () use ($path, $therapist, $plan): void {
            planChangeThrough($path, $therapist, $plan);

            Event::assertNotDispatched(TherapistPlanChanged::class);

            throw new RuntimeException('rolled back');
        }))->toThrow(RuntimeException::class, 'rolled back');

        Event::assertNotDispatched(TherapistPlanChanged::class);

        DB::transaction(fn () => planChangeThrough($path, $therapist, $plan));

        expect(planChangedFor($therapist))->toBe(1);
    })->with(['admin assign', 'admin edit', 'self-service demo payment', 'whish checkout']);

    it('fires for every therapist on a plan whose automation was edited', function (): void {
        $plan = planChangeCatalogPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $therapists = User::factory()->therapist()->count(2)->create();

        foreach ($therapists as $therapist) {
            Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);
        }

        [$elsewhere] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

        (new DispatchTherapistPlanChangedForPlanJob((int) $plan->id))->handle(app(SubscriptionRepository::class));

        expect(planChangedFor($therapists[0]))->toBe(1)
            ->and(planChangedFor($therapists[1]))->toBe(1)
            ->and(planChangedFor($elsewhere))->toBe(0);
    });
});
