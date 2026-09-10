<?php

declare(strict_types=1);

use App\Console\Commands\SendMonthlyNeglectedCasesReportCommand;
use App\Console\Commands\SendSubscriptionExpiryWhatsAppCommand;
use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Mail\MonthlyNeglectedCasesReportMail;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Therapists\Listeners\SendTherapistActivationMessageListener;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::create(2026, 7, 22, 10, 0, 0, 'Asia/Beirut'));
    config([
        'app.timezone' => 'Asia/Beirut',
        'services.twilio.whatsapp_appointment_reminder_template' => 'HXfea8bae2f376b88e6c789c5d7b207e7a',
        'services.twilio.whatsapp_subscription_expiry_template' => 'HX3714384b3731ffa26888e4694293d62a',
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

        $appointment = app(IAppointmentService::class)->create(
            gatingCreateData($therapist, $patient),
        );

        expect($appointment->reminder_job_id)->toBeNull();
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
        expect(AuditLog::query()->where('action', 'reminder.skipped_feature_gate')->count())->toBe(1);
    });

    it('dispatches reminders for Basic-plan therapists on create', function (): void {
        [$therapist] = gatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
        $patient = gatingPatient($therapist);

        $appointment = app(IAppointmentService::class)->create(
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

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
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

        app(IAppointmentService::class)->update(new UpdateAppointmentData(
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

        app(IAppointmentService::class)->revertToScheduled($appointment->id, $therapist->id);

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

        app(IAppointmentService::class)->revertToScheduled($appointment->id, $therapist->id);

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
        $this->app->instance(IMessageChannel::class, new class($sent) implements IMessageChannel {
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
            ->handle(app(IMessageChannel::class), app(\App\Domains\System_Loggings\Interface\Services\IAuditLogService::class));
    });

    it('still sends manual patient activation for a Starter-plan therapist', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        assignTherapistStarterPlan($therapistUser);
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

        $dispatcher = $this->mock(INotificationDispatcher::class);
        $dispatcher->shouldReceive('sendActivationMessage')->once()->andReturnTrue();

        $patient = app(IPatientService::class)->createForTherapist(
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

        app(SendPatientActivationAction::class)->execute(new SendPatientActivationData(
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
