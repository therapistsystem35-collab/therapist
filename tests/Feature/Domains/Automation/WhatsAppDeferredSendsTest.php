<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Auth\Actions\NotifyAccountLockoutAction;
use App\Core\Auth\Actions\SendLoginReadyMessageAction;
use App\Core\Auth\Jobs\DispatchAccountLockoutNotificationJob;
use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Jobs\ProcessMetaWhatsAppWebhookJob;
use App\Domains\Automation\Jobs\SendQueuedWhatsAppJob;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Listeners\SendActivationMessageListener;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Subscriptions\Jobs\SendSubscriptionExpiryWhatsAppJob;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Therapists\Actions\ResendTherapistActivationAction;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\Jobs\SendTherapistActivationWhatsAppJob;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

require_once __DIR__.'/Support/WhatsAppSafetyTestHelpers.php';
require_once __DIR__.'/../Appointments/Support/AppointmentReminderTestHelpers.php';

afterEach(function (): void {
    Carbon::setTestNow();
});

function deferredRunReminder(SendAppointmentReminderJob $job): void
{
    $job->handle(app(AppointmentReminderService::class));
}

function deferredKillSwitch(bool $enabled): void
{
    app(AdminSettingService::class)->getOrCreate()->forceFill(['whatsapp_reminders_enabled' => $enabled])->save();
}

/**
 * @return array{0: SendAppointmentReminderJob, 1: AppointmentSchedule, 2: string}
 */
function deferredReminderJob(array $appointment = []): array
{
    [$therapist] = reminderTherapist();
    $patient = reminderPatient($therapist);
    $jobId = (string) Str::uuid();
    $model = reminderAppointment($therapist, $patient, array_merge(['reminder_job_id' => $jobId], $appointment));

    return [new SendAppointmentReminderJob($model->id, $jobId), $model, $jobId];
}

/**
 * @return list<SendAppointmentReminderJob>
 */
function deferredPushedReminders(): array
{
    return array_map(static fn (array $row) => $row['job'], Queue::pushedJobs()[SendAppointmentReminderJob::class] ?? []);
}

function deferredOtpUser(string $code = '123456'): User
{
    return User::factory()->patient()->create([
        'phone' => '+96170333333',
        'otp_code' => Hash::make($code),
        'otp_expires_at' => now()->addMinutes(10),
    ]);
}

/** A full standard budget, a cooldown, the 95% pause and the kill switch off, all at once. */
function deferredEverythingHeld(): void
{
    config(['whatsapp.daily_recipient_limit' => 20]);
    waSafetyFillRecipientWindow(19);
    waSafetyFillStandardSecond();
    app(WhatsAppSendBudget::class)->coolDown(120);
    deferredKillSwitch(false);
}

function deferredPortalPatient(): array
{
    $therapist = User::factory()->therapist()->create();
    $patientUser = User::factory()->patient()->create(['phone' => '+96170555555', 'first_name' => 'Rana']);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $therapist->id]);

    return [$patientUser, $patient];
}

function deferredQueuedJob(): SendQueuedWhatsAppJob
{
    return Queue::pushedJobs()[SendQueuedWhatsAppJob::class][0]['job'];
}

// ─── Reminders ─────────────────────────────────────────────────────────────

describe('appointment reminders', function (): void {
    beforeEach(function (): void {
        reminderBootstrapTestClock();
        $this->channel = waSafetyGuard();
    });

    it('re-dispatches a deferred reminder on the whatsapp queue with the same job id and without using a try', function (): void {
        [$job, $appointment, $jobId] = deferredReminderJob();
        waSafetyFillStandardSecond();

        $job->withFakeQueueInteractions();
        $job->job->attempts = 1;
        deferredRunReminder($job);

        $job->assertNotFailed();
        $job->assertNotReleased();
        $copies = deferredPushedReminders();

        expect($this->channel->attempts)->toBe(0)
            ->and($copies)->toHaveCount(1)
            ->and($copies[0]->jobId)->toBe($jobId)
            ->and($copies[0]->appointmentId)->toBe($appointment->id)
            ->and($copies[0]->queue)->toBe('whatsapp')
            ->and($copies[0]->deferrals)->toBe(1)
            ->and($copies[0]->throttleRetries)->toBe(0)
            ->and($copies[0]->delay?->greaterThan(now()))->toBeTrue()
            ->and($appointment->fresh()->reminder_job_id)->toBe($jobId);

        Carbon::setTestNow($copies[0]->delay);
        deferredRunReminder($copies[0]);

        expect($this->channel->messages)->toHaveCount(1)
            ->and($appointment->fresh()->reminder_sent_at)->not->toBeNull();
    });

    it('fails a permanent Meta refusal at once instead of retrying it', function (): void {
        [$job] = deferredReminderJob();
        $this->channel->failures = [waSafetyMetaFailure(131026)];

        $job->withFakeQueueInteractions();
        $job->job->attempts = 1;
        deferredRunReminder($job);

        $job->assertFailedWith(MessageDeliveryException::class);
        $job->assertNotReleased();
        expect($this->channel->attempts)->toBe(1)
            ->and(AuditLog::query()->where('action', 'reminder.failed_final')->count())->toBe(1);
    });

    it('still retries a delivery that only failed its bookkeeping', function (): void {
        [$job] = deferredReminderJob();
        $this->channel->failures = [MessageDeliveryException::afterDelivery('reminder state could not be persisted')];

        $job->withFakeQueueInteractions();
        $job->job->attempts = 1;
        deferredRunReminder($job);

        expect($job->job->releaseDelay)->toBe(60);
        $job->assertNotFailed();
    });

    it('backs off a Meta throttle and gives up after the cap with one failed row', function (int $code): void {
        [$job] = deferredReminderJob();
        $this->channel->failures = array_fill(0, 7, waSafetyMetaFailure($code));
        dispatch($job);

        $delays = [];
        waSafetyDrain(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use (&$delays): void {
            if ($job->delay instanceof DateTimeInterface) {
                $delays[$job->throttleRetries] = $job->delay->getTimestamp();
            }
            deferredRunReminder($job);
        });

        expect($this->channel->attempts)->toBe(7)
            ->and($this->channel->messages)->toBeEmpty()
            ->and(collect(deferredPushedReminders())->max('throttleRetries'))->toBe(6)
            ->and(AuditLog::query()->where('action', 'reminder.failed_final')->count())->toBe(1)
            ->and(OutboundMessage::query()->where('status', OutboundMessage::STATUS_FAILED)->where('error_code', (string) $code)->count())->toBe(1);
    })->with([130429, 131048, 80007, 131056]);

    it('backs 131048 and 80007 off exactly like 130429: base doubling per throttle, plus jitter', function (int $code): void {
        [$job] = deferredReminderJob();
        $this->channel->failures = array_fill(0, 4, waSafetyMetaFailure($code));
        dispatch($job);

        // Seconds from each throttle to the copy it queued, keyed by that copy's throttle count.
        $waits = [];
        waSafetyDrain(SendAppointmentReminderJob::class, function (SendAppointmentReminderJob $job) use (&$waits): void {
            $before = count(deferredPushedReminders());
            $ranAt = now()->getTimestamp();
            deferredRunReminder($job);
            $pushed = deferredPushedReminders();

            if (count($pushed) > $before && end($pushed)->throttleRetries > $job->throttleRetries) {
                $waits[end($pushed)->throttleRetries] = end($pushed)->delay->getTimestamp() - $ranAt;
            }
        });

        expect($this->channel->messages)->toHaveCount(1)
            ->and(array_keys($waits))->toBe([1, 2, 3, 4])
            ->and($waits[1])->toBeBetween(5, 10)
            ->and($waits[2])->toBeBetween(10, 15)
            ->and($waits[3])->toBeBetween(20, 25)
            ->and($waits[4])->toBeBetween(40, 45);
    })->with([130429, 131048, 80007]);

    it('drops a deferred reminder once its session has started', function (): void {
        reminderUseZone('Asia/Beirut', 2026, 7, 22, 10, 0);
        [$job, $appointment] = deferredReminderJob(['date' => '2026-07-22', 'time' => '10:05:00']);
        waSafetyFillStandardSecond();

        deferredRunReminder($job);
        $copy = deferredPushedReminders()[0];

        Carbon::setTestNow(now()->addMinutes(6));
        deferredRunReminder($copy);

        expect($this->channel->attempts)->toBe(0)
            ->and(AuditLog::query()->where('action', 'reminder.skipped_deferred_past_start')->where('entity_id', $appointment->id)->count())->toBe(1)
            ->and($appointment->fresh()->reminder_job_id)->toBeNull();
    });

    it('still sends a reminder that was never deferred, as before', function (): void {
        reminderUseZone('Asia/Beirut', 2026, 7, 22, 10, 0);
        [$job] = deferredReminderJob(['date' => '2026-07-22', 'time' => '09:55:00']);

        deferredRunReminder($job);

        expect($this->channel->messages)->toHaveCount(1);
    });

    it('stops a deferred reminder when the kill switch is turned off', function (): void {
        [$job, $appointment] = deferredReminderJob();
        waSafetyFillStandardSecond();
        deferredRunReminder($job);

        deferredKillSwitch(false);
        Carbon::setTestNow(now()->addMinute());
        deferredRunReminder(deferredPushedReminders()[0]);

        expect($this->channel->attempts)->toBe(0)
            ->and($appointment->fresh()->reminder_sent_at)->toBeNull()
            ->and(AuditLog::query()->where('action', 'reminder.skipped_whatsapp_reminders_disabled')->count())->toBe(1);
    });

    it('stops a deferred reminder when the patient opts out', function (): void {
        [$job, $appointment] = deferredReminderJob();
        waSafetyFillStandardSecond();
        deferredRunReminder($job);

        Patient::query()->whereKey($appointment->patient_id)->update(['appointment_reminders_enabled' => false]);
        Carbon::setTestNow(now()->addMinute());
        deferredRunReminder(deferredPushedReminders()[0]);

        expect($this->channel->attempts)->toBe(0)
            ->and($appointment->fresh()->reminder_sent_at)->toBeNull()
            ->and(AuditLog::query()->where('action', 'reminder.skipped_patient_opted_out')->count())->toBe(1);
    });

    it('sends a noon burst of 30 reminders to 30 patients with no per-number deferral', function (): void {
        $reasons = [];
        Log::listen(function (MessageLogged $log) use (&$reasons): void {
            if ($log->message === 'whatsapp.send_deferred') {
                $reasons[] = $log->context['reason'];
            }
        });

        for ($t = 0; $t < 3; $t++) {
            [$therapist] = reminderTherapist();

            for ($p = 0; $p < 10; $p++) {
                $patient = reminderPatient($therapist, '+9617'.str_pad((string) (2_000_000 + $t * 10 + $p), 7, '0', STR_PAD_LEFT));
                $jobId = (string) Str::uuid();
                $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);
                dispatch(new SendAppointmentReminderJob($appointment->id, $jobId));
            }
        }

        waSafetyDrain(SendAppointmentReminderJob::class, deferredRunReminder(...));

        expect($this->channel->messages)->toHaveCount(30)
            ->and(collect($this->channel->messages)->pluck('to')->unique())->toHaveCount(30)
            ->and(collect($reasons)->reject(fn (string $reason): bool => str_starts_with($reason, 'window_')))->toBeEmpty();
    });

    // Slow (about 900 reminders through the real reminder service). Excluded by default in
    // phpunit.xml; run it with: php artisan test --group=stress
    it('eventually sends 900 reminders across 30 therapists, none dropped and none after its session started', function (): void {
        reminderUseZone('Asia/Beirut', 2026, 7, 22, 12, 0);
        $start = Carbon::create(2026, 7, 22, 14, 30, 0, 'Asia/Beirut');
        $ids = [];

        for ($t = 0; $t < 30; $t++) {
            [$therapist] = reminderTherapist();

            for ($p = 0; $p < 30; $p++) {
                $patient = reminderPatient($therapist, '+9617'.str_pad((string) (3_000_000 + $t * 30 + $p), 7, '0', STR_PAD_LEFT));
                $jobId = (string) Str::uuid();
                $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId, 'date' => '2026-07-22', 'time' => '14:30:00']);
                $ids[] = $appointment->id;
                dispatch(new SendAppointmentReminderJob($appointment->id, $jobId));
            }
        }

        // Two workers at about 25 sends a second between them: faster than the 18 a second the
        // standard share allows, so the batch runs into the second and minute windows.
        $runs = waSafetyDrain(SendAppointmentReminderJob::class, deferredRunReminder(...), secondsPerRun: 0.04);

        $lastSent = collect($this->channel->sentAt)->max();
        expect($runs)->toBeGreaterThan(900);

        expect($this->channel->messages)->toHaveCount(900)
            ->and(AppointmentSchedule::query()->whereIn('id', $ids)->whereNull('reminder_sent_at')->count())->toBe(0)
            ->and($lastSent->lt($start))->toBeTrue()
            ->and(AuditLog::query()->where('action', 'reminder.skipped_deferred_past_start')->count())->toBe(0)
            ->and(AuditLog::query()->where('action', 'reminder.failed_final')->count())->toBe(0);
    })->group('stress');
});

// ─── Urgent: OTP and account locked ───────────────────────────────────────

describe('urgent sends', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 11, 2, 12, 0, 0, 'UTC'));
        Queue::fake();
        $this->channel = waSafetyGuard();
        User::factory()->admin()->create();
    });

    it('sends a login code on whatsapp-otp through a full standard budget, a cooldown, the 95% pause and the kill switch', function (): void {
        $user = deferredOtpUser();
        deferredEverythingHeld();

        $job = new DispatchPasswordResetOtpJob((int) $user->id, '123456', 'whatsapp', '+96170333333');
        app()->call([$job, 'handle']);

        expect($job->queue)->toBe('whatsapp-otp')
            ->and($this->channel->messages)->toHaveCount(1)
            ->and($this->channel->messages[0]->template?->template)->toBe(WhatsAppTemplate::VerificationCode)
            ->and(AuditLog::query()->where('action', 'password_recovery.otp_sent')->count())->toBe(1)
            ->and((new DispatchPasswordResetOtpJob(1, '123456', 'email'))->queue)->toBeNull();
    });

    it('sends account_locked on whatsapp-otp through a full standard budget, the 95% pause and the kill switch', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96170444444', 'email' => null]);
        deferredEverythingHeld();

        app(NotifyAccountLockoutAction::class)->execute($user);

        Queue::assertPushedOn('whatsapp-otp', DispatchAccountLockoutNotificationJob::class);
        $job = Queue::pushedJobs()[DispatchAccountLockoutNotificationJob::class][0]['job'];
        app()->call([$job, 'handle']);

        expect($this->channel->messages)->toHaveCount(1)
            ->and($this->channel->messages[0]->template?->template)->toBe(WhatsAppTemplate::AccountLocked)
            ->and(AuditLog::query()->where('action', 'user.account_lockout_notified')->count())->toBe(1);
    });

    it('drops a deferred login code once it expired or a newer code replaced it', function (string $case): void {
        $user = deferredOtpUser();
        for ($i = 0; $i < (int) config('whatsapp.limits.per_second'); $i++) {
            RateLimiter::hit('whatsapp:send:second', 1);
        }

        app()->call([new DispatchPasswordResetOtpJob((int) $user->id, '123456', 'whatsapp', '+96170333333'), 'handle']);
        $copy = Queue::pushedJobs()[DispatchPasswordResetOtpJob::class][0]['job'];

        expect($copy->queue)->toBe('whatsapp-otp')->and($copy->deferrals)->toBe(1);

        if ($case === 'expired') {
            Carbon::setTestNow(now()->addMinutes(11));
        } else {
            $user->forceFill(['otp_code' => Hash::make('654321')])->save();
            Carbon::setTestNow(now()->addSeconds(5));
        }

        app()->call([$copy, 'handle']);

        expect($this->channel->attempts)->toBe(0)
            ->and(AuditLog::query()->where('action', 'password_recovery.otp_sent')->count())->toBe(0);
    })->with(['expired', 'replaced']);
});

// ─── Subscription expiry ───────────────────────────────────────────────────

it('puts a deferred subscription notice back to queued and sends it on the delayed copy', function (): void {
    Carbon::setTestNow('2026-07-22 10:15:00');
    Queue::fake();
    $channel = waSafetyGuard();
    $user = User::factory()->therapist()->create(['first_name' => 'Maya', 'last_name' => 'Haddad', 'phone' => '+96170123456']);
    assignTherapistBasicAutomationPlan($user);
    TherapistProfile::factory()->physicalTherapist()->for($user)->create(['subscription_ends_at' => now()->addHours(23)]);

    $this->artisan('theralink:send-subscription-expiry-whatsapp')->assertSuccessful();
    Queue::assertPushedOn('whatsapp', SendSubscriptionExpiryWhatsAppJob::class);
    $delivery = SubscriptionExpiryWhatsAppDelivery::query()->sole();

    waSafetyFillStandardSecond();
    $first = Queue::pushedJobs()[SendSubscriptionExpiryWhatsAppJob::class][0]['job'];
    app()->call([$first, 'handle']);

    expect($delivery->fresh()->status)->toBe(SubscriptionExpiryWhatsAppDelivery::STATUS_QUEUED)
        ->and($channel->attempts)->toBe(0);

    $copy = Queue::pushedJobs()[SendSubscriptionExpiryWhatsAppJob::class][1]['job'];
    Carbon::setTestNow($copy->delay);
    app()->call([$copy, 'handle']);

    expect($channel->messages)->toHaveCount(1)
        ->and($delivery->fresh()->status)->toBe(SubscriptionExpiryWhatsAppDelivery::STATUS_SENT);
});

// ─── Synchronous sends (S1) ────────────────────────────────────────────────

describe('synchronous sends', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 11, 2, 12, 0, 0, 'UTC'));
        Queue::fake();
        $this->channel = waSafetyGuard();
        $this->admin = User::factory()->admin()->create();
    });

    it('sends a patient activation now when the budget allows', function (): void {
        [$patientUser, $patient] = deferredPortalPatient();

        app(SendActivationMessageListener::class)->handle(new PatientPortalAccountCreated($patientUser, (int) $this->admin->id));

        Queue::assertNotPushed(SendQueuedWhatsAppJob::class);
        expect($this->channel->messages)->toHaveCount(1)
            ->and(AuditLog::query()->where('action', 'patient.portal_activation_sent')->where('entity_id', $patient->id)->count())->toBe(1);
    });

    it('queues a patient activation the budget holds, audits it queued, and audits it sent once it goes out', function (): void {
        [$patientUser, $patient] = deferredPortalPatient();
        waSafetyFillStandardSecond();

        app(SendActivationMessageListener::class)->handle(new PatientPortalAccountCreated($patientUser, (int) $this->admin->id));

        Queue::assertPushedOn('whatsapp', SendQueuedWhatsAppJob::class);
        expect($this->channel->attempts)->toBe(0)
            ->and(AuditLog::query()->where('action', 'patient.portal_activation_queued')->where('entity_id', $patient->id)->where('user_id', $this->admin->id)->count())->toBe(1)
            ->and(AuditLog::query()->where('action', 'patient.portal_activation_sent')->count())->toBe(0)
            ->and(deferredQueuedJob())->toBeInstanceOf(ShouldBeEncrypted::class);

        $job = deferredQueuedJob();
        Carbon::setTestNow($job->delay);
        app()->call([$job, 'handle']);

        expect($this->channel->messages)->toHaveCount(1)
            ->and(AuditLog::query()->where('action', 'patient.portal_activation_sent')->where('entity_id', $patient->id)->where('user_id', $this->admin->id)->count())->toBe(1);
    });

    it('does not send a queued activation once the kill switch is off', function (): void {
        [$patientUser] = deferredPortalPatient();
        waSafetyFillStandardSecond();
        app(SendActivationMessageListener::class)->handle(new PatientPortalAccountCreated($patientUser, (int) $this->admin->id));

        deferredKillSwitch(false);
        $job = deferredQueuedJob();
        Carbon::setTestNow($job->delay);
        app()->call([$job, 'handle']);

        expect($this->channel->attempts)->toBe(0)
            ->and(AuditLog::query()->where('action', 'patient.portal_activation_sent')->count())->toBe(0);
    });

    it('queues a login-ready message the budget holds and audits it queued', function (): void {
        [$patientUser] = deferredPortalPatient();
        waSafetyFillStandardSecond();

        app(SendLoginReadyMessageAction::class)->execute($patientUser);

        Queue::assertPushedOn('whatsapp', SendQueuedWhatsAppJob::class);
        expect(AuditLog::query()->where('action', 'patient.login_ready_message_queued')->where('entity_id', $patientUser->id)->count())->toBe(1)
            ->and(deferredQueuedJob()->sentAudit?->action)->toBe('patient.login_ready_message_sent');
    });

    it('queues a therapist activation resend the budget holds, audits it queued and still reports success', function (): void {
        $user = User::factory()->therapist()->create(['phone' => '+96170666666']);
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
        app(AccountActivationService::class)->issueActivationUrl($user);
        waSafetyFillStandardSecond();

        $result = app(ResendTherapistActivationAction::class)->execute(new ResendTherapistActivationData(
            therapistId: (int) $profile->id,
            actorUserId: (int) $this->admin->id,
        ));

        // The resend runs in its own queued job; run it, then the budget holds the message.
        $resend = Queue::pushedJobs()[SendTherapistActivationWhatsAppJob::class][0]['job'];
        app()->call([$resend, 'handle']);

        Queue::assertPushedOn('whatsapp', SendQueuedWhatsAppJob::class);
        expect($result)->toBeTrue()
            ->and(AuditLog::query()->where('action', 'therapist.activation_message_queued')->where('entity_id', $user->id)->count())->toBe(1);
    });

});

// ─── Jobs queued before this change ────────────────────────────────────────

describe('jobs serialised in the old shape', function (): void {
    beforeEach(function (): void {
        reminderBootstrapTestClock();
        $this->channel = waSafetyGuard();
    });

    it('runs a reminder job queued before the deferral counters existed', function (): void {
        [$job] = deferredReminderJob();
        $old = unserialize(waSafetySerializedWithout($job, ['deferrals', 'throttleRetries', 'deferredSince']));

        expect($old->deferrals)->toBe(0)->and($old->deferredSince)->toBeNull();
        deferredRunReminder($old);

        expect($this->channel->messages)->toHaveCount(1);
    });

    it('runs an OTP, a lockout and a subscription job queued in the old shape', function (): void {
        User::factory()->admin()->create();
        $user = User::factory()->patient()->create(['phone' => '+96170777777', 'otp_code' => Hash::make('111111'), 'otp_expires_at' => now()->addMinutes(10)]);

        foreach ([
            new DispatchPasswordResetOtpJob((int) $user->id, '111111', 'whatsapp', '+96170777777'),
            new DispatchAccountLockoutNotificationJob((int) $user->id, 'whatsapp', '+96170777777'),
        ] as $job) {
            $old = unserialize(waSafetySerializedWithout($job, ['deferrals', 'throttleRetries', 'deferredSince']));
            app()->call([$old, 'handle']);
        }

        $subscription = unserialize(waSafetySerializedWithout(new SendSubscriptionExpiryWhatsAppJob(999_999), ['deferrals', 'throttleRetries', 'deferredSince']));
        app()->call([$subscription, 'handle']);

        expect($this->channel->messages)->toHaveCount(2);
    });

    it('runs a webhook job queued before account events existed', function (): void {
        $old = unserialize(waSafetySerializedWithout(new ProcessMetaWhatsAppWebhookJob([], []), ['account']));

        expect($old->account)->toBe([]);
        app()->call([$old, 'handle']);
    });
});
