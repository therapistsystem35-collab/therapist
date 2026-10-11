<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\ActivityDescriptionResolver;
use App\Core\Audit\Support\ActivityLabels;
use App\Core\Auth\Jobs\DispatchPasswordResetOtpJob;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\SendAppointmentReminderJob;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\AppointmentReminderClaimToken;
use App\Domains\Automation\Services\NotificationDispatcher;
use App\Domains\Patients\Actions\Patient\SetPatientAppointmentRemindersAction;
use App\Domains\Patients\DTO\Patient\SetPatientAppointmentRemindersData;
use App\Domains\Patients\Exceptions\PatientRemindersTurnedOffByPatientException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Profile as PatientProfilePage;
use App\Filament\Physio\Patients\Pages\PatientProfile as PhysioPatientProfilePage;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../Appointments/Support/AppointmentReminderTestHelpers.php';

beforeEach(function (): void {
    reminderBootstrapTestClock();
    $this->channel = reminderBindRecordingChannel();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function remindersSet(Patient $patient, User $actor, bool $enabled): Patient
{
    return app(SetPatientAppointmentRemindersAction::class)->execute(
        new SetPatientAppointmentRemindersData((int) $patient->id, (int) $actor->id, $enabled),
    );
}

function remindersOptedOutPatient(User $therapist, string $by = 'therapist'): Patient
{
    $patient = reminderPatient($therapist);
    $patient->forceFill([
        'appointment_reminders_enabled' => false,
        'appointment_reminders_disabled_by' => $by,
    ])->save();

    return $patient->fresh();
}

function remindersOptOutAudits(): int
{
    return AuditLog::query()->where('action', 'reminder.skipped_patient_opted_out')->count();
}

describe('gate: no reminder is armed for an opted-out patient', function (): void {
    it('skips create, reschedule and restore and audits each skip', function (): void {
        [$therapist] = reminderTherapist();
        $patient = remindersOptedOutPatient($therapist);

        $created = app(AppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-25'),
        );

        expect($created->reminder_job_id)->toBeNull()
            ->and(remindersOptOutAudits())->toBe(1);

        app(AppointmentService::class)->update(new UpdateAppointmentData(
            appointmentId: $created->id,
            date: '2026-07-26',
            time: '16:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ), $therapist->id);

        expect($created->fresh()->reminder_job_id)->toBeNull()
            ->and(remindersOptOutAudits())->toBe(2);

        app(AppointmentReminderService::class)->reconcileAfterRestore($created->id, $therapist->id);
        expect(remindersOptOutAudits())->toBe(3);

        $cancelled = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-28',
            'status' => AppointmentStatus::Cancelled->value,
        ]);
        app(AppointmentService::class)->revertToScheduled($cancelled->id, $therapist->id);

        expect($cancelled->fresh()->reminder_job_id)->toBeNull()
            ->and(remindersOptOutAudits())->toBe(4);
        Queue::assertNotPushed(SendAppointmentReminderJob::class);
    });

    it('still arms an opted-in patient on the same path', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);

        $created = app(AppointmentService::class)->create(
            reminderCreateData($therapist, $patient, '2026-07-25'),
        );

        expect($created->reminder_job_id)->not->toBeNull()
            ->and(remindersOptOutAudits())->toBe(0);
    });

    it('skips the fixed-time batch for an opted-out patient', function (): void {
        [$therapist, $profile] = reminderTherapist();
        $profile->forceFill(['reminder_mode' => ReminderMode::FixedTime, 'reminder_time' => '09:00:00'])->save();
        $optedOut = remindersOptedOutPatient($therapist);
        $optedIn = reminderPatient($therapist, '+96170222222');
        $skipped = reminderAppointment($therapist, $optedOut, ['date' => '2026-07-23', 'time' => '08:00:00']);
        $queued = reminderAppointment($therapist, $optedIn, ['date' => '2026-07-23', 'time' => '08:00:00']);

        $service = app(AppointmentReminderService::class);
        $service->queueForFixedTimeBatch($skipped);
        $service->queueForFixedTimeBatch($queued);

        expect($skipped->fresh()->reminder_job_id)->toBeNull()
            ->and($queued->fresh()->reminder_job_id)->not->toBeNull()
            ->and(remindersOptOutAudits())->toBe(1);
    });
});

describe('send time', function (): void {
    it('sends nothing for a job queued before the opt-out and clears the job id', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $jobId = (string) Str::uuid();
        $appointment = reminderAppointment($therapist, $patient, ['reminder_job_id' => $jobId]);

        // Flipped behind the Action's back: send() must still hold the line.
        $patient->forceFill(['appointment_reminders_enabled' => false])->save();

        app(AppointmentReminderService::class)->send($appointment->id, $jobId, 1);

        expect($this->channel->messages)->toBeEmpty()
            ->and($appointment->fresh()->reminder_job_id)->toBeNull()
            ->and($appointment->fresh()->reminder_sent_at)->toBeNull()
            ->and(remindersOptOutAudits())->toBe(1);
    });
});

describe('turning reminders off', function (): void {
    it('cancels unclaimed scheduled reminders and leaves a claimed in-flight row alone', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $pending = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-25',
            'reminder_job_id' => (string) Str::uuid(),
        ]);
        $claim = AppointmentReminderClaimToken::mint();
        $claimed = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-26',
            'reminder_job_id' => $claim,
        ]);
        $sent = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-27',
            'reminder_sent_at' => now()->subHour(),
        ]);

        remindersSet($patient, $therapist, false);

        expect($pending->fresh()->reminder_job_id)->toBeNull()
            ->and($claimed->fresh()->reminder_job_id)->toBe($claim)
            ->and($sent->fresh()->reminder_sent_at)->not->toBeNull();

        $entry = AuditLog::query()->where('action', 'patient.appointment_reminders_updated')->sole();
        expect($entry->new_values['appointment_reminders_enabled'])->toBeFalse()
            ->and($entry->new_values['source'])->toBe('therapist')
            ->and($entry->new_values['pending_reminders_cancelled'])->toBe(1)
            ->and($entry->old_values['appointment_reminders_enabled'])->toBeTrue();
    });
});

describe('turning reminders on', function (): void {
    it('re-arms future unsent rows only', function (): void {
        [$therapist] = reminderTherapist();
        $patient = remindersOptedOutPatient($therapist);
        $future = reminderAppointment($therapist, $patient, ['date' => '2026-07-25']);
        $alreadySent = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-26',
            'reminder_sent_at' => now()->subHour(),
        ]);
        $past = reminderAppointment($therapist, $patient, ['date' => '2026-07-20']);
        $cancelled = reminderAppointment($therapist, $patient, [
            'date' => '2026-07-27',
            'status' => AppointmentStatus::Cancelled->value,
        ]);
        $guest = reminderAppointment($therapist, $patient, ['date' => '2026-07-28']);
        $guest->forceFill(['patient_id' => null, 'guest_patient_name' => 'Walk In'])->save();

        remindersSet($patient, $therapist, true);

        expect($future->fresh()->reminder_job_id)->not->toBeNull()
            ->and($alreadySent->fresh()->reminder_job_id)->toBeNull()
            ->and($alreadySent->fresh()->reminder_sent_at)->not->toBeNull()
            ->and($past->fresh()->reminder_job_id)->toBeNull()
            ->and($cancelled->fresh()->reminder_job_id)->toBeNull()
            ->and($guest->fresh()->reminder_job_id)->toBeNull();

        $fresh = $patient->fresh();
        expect($fresh->appointment_reminders_enabled)->toBeTrue()
            ->and($fresh->appointment_reminders_disabled_by)->toBeNull();

        $entry = AuditLog::query()->where('action', 'patient.appointment_reminders_updated')->sole();
        expect($entry->new_values['reminders_rearmed'])->toBe(1);
    });
});

describe('who can change it', function (): void {
    it('blocks the therapist from turning reminders on after the patient turned them off', function (): void {
        [$therapist] = reminderTherapist();
        $patient = remindersOptedOutPatient($therapist, 'patient');

        expect(fn () => remindersSet($patient, $therapist, true))
            ->toThrow(PatientRemindersTurnedOffByPatientException::class);
        expect($patient->fresh()->appointment_reminders_enabled)->toBeFalse();
    });

    it('blocks the therapist after a guardian turned reminders off, and lets the guardian turn them on', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $guardian = User::factory()->patient()->create();
        GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $patient->id]);

        remindersSet($patient, $guardian, false);
        expect($patient->fresh()->appointment_reminders_disabled_by)->toBe('guardian');

        expect(fn () => remindersSet($patient, $therapist, true))
            ->toThrow(PatientRemindersTurnedOffByPatientException::class);

        remindersSet($patient, $guardian, true);
        expect($patient->fresh()->appointment_reminders_enabled)->toBeTrue();
    });

    it('lets the patient turn reminders on after the therapist turned them off', function (): void {
        [$therapist] = reminderTherapist();
        $patient = remindersOptedOutPatient($therapist, 'therapist');

        remindersSet($patient, $patient->user, true);

        expect($patient->fresh()->appointment_reminders_enabled)->toBeTrue();
    });

    it('rejects another therapist, another patient and a revoked guardian', function (): void {
        [$owner] = reminderTherapist();
        [$other] = reminderTherapist('Omar', 'Khoury');
        $patient = reminderPatient($owner);
        $stranger = User::factory()->patient()->create();
        $revoked = User::factory()->patient()->create();
        GuardianPatient::factory()->create([
            'guardian_user_id' => $revoked->id,
            'patient_id' => $patient->id,
            'revoked_at' => now(),
        ]);

        foreach ([$other, $stranger, $revoked] as $actor) {
            expect(fn () => remindersSet($patient, $actor, false))->toThrow(AuthorizationException::class);
        }

        expect($patient->fresh()->appointment_reminders_enabled)->toBeTrue()
            ->and(AuditLog::query()->where('action', 'patient.appointment_reminders_updated')->count())->toBe(0);
    });

    it('does nothing and writes no audit entry when the state does not change', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);

        remindersSet($patient, $therapist, true);

        expect(AuditLog::query()->where('action', 'patient.appointment_reminders_updated')->count())->toBe(0);
    });
});

describe('pages', function (): void {
    it('lets a therapist toggle from the profile page and refuses another therapist', function (): void {
        [$therapist] = reminderTherapist();
        [$other] = reminderTherapist('Omar', 'Khoury');
        $patient = reminderPatient($therapist);
        $token = EncryptedId::encode((int) $patient->id);

        $this->actingAs($therapist);
        $component = Livewire::withQueryParams(['patient_id' => $token])
            ->test(PhysioPatientProfilePage::class)
            ->assertSee('Turn off appointment reminders')
            ->call('setAppointmentReminders', false);

        expect($patient->fresh()->appointment_reminders_enabled)->toBeFalse();
        $component->assertSee('Reminders off')->assertSee('Turn on appointment reminders');

        $this->actingAs($other);
        Livewire::withQueryParams(['patient_id' => $token])
            ->test(PhysioPatientProfilePage::class)
            ->assertForbidden();
    });

    it('shows a disabled line to the therapist when the patient turned reminders off', function (): void {
        [$therapist] = reminderTherapist();
        $patient = remindersOptedOutPatient($therapist, 'patient');

        $this->actingAs($therapist);
        Livewire::withQueryParams(['patient_id' => EncryptedId::encode((int) $patient->id)])
            ->test(PhysioPatientProfilePage::class)
            ->assertSee('Turned off by patient')
            ->assertDontSee('Turn on appointment reminders');
    });

    it('saves the preference from the Patient panel profile', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);

        $this->actingAs($patient->user);
        Livewire::test(PatientProfilePage::class)
            ->assertSee('Appointment reminders')
            ->call('saveReminderPreference', false);

        $fresh = $patient->fresh();
        expect($fresh->appointment_reminders_enabled)->toBeFalse()
            ->and($fresh->appointment_reminders_disabled_by)->toBe('patient');
    });

    it('lets a guardian toggle only for a linked patient', function (): void {
        [$therapist] = reminderTherapist();
        $patient = reminderPatient($therapist);
        $guardian = User::factory()->patient()->create(['is_active' => true]);
        GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $patient->id]);

        $this->actingAs($guardian);
        Livewire::test(PatientProfilePage::class)
            ->set('selectedPatientId', $patient->id)
            ->call('saveReminderPreference', false);

        expect($patient->fresh()->appointment_reminders_disabled_by)->toBe('guardian');
    });
});

describe('other messages are untouched', function (): void {
    it('still sends the activation message and the OTP to an opted-out patient', function (): void {
        [$therapist] = reminderTherapist();
        $patient = remindersOptedOutPatient($therapist);
        $user = $patient->user;
        $user->forceFill(['phone' => '+96170111111'])->save();

        $sent = app(NotificationDispatcher::class)->sendActivationMessage(
            $user,
            'https://example.test/activate/abc',
            'abc',
        );

        expect($sent)->toBeTrue()
            ->and($this->channel->messages)->toHaveCount(1);

        (new DispatchPasswordResetOtpJob((int) $user->id, '123456', 'whatsapp', '+96170111111'))
            ->handle($this->channel, app(App\Core\Audit\Services\AuditLogService::class));

        expect($this->channel->messages)->toHaveCount(2);
    });
});

describe('audit wording', function (): void {
    it('labels and words the new actions', function (): void {
        $labels = new ActivityLabels;
        $resolver = new ActivityDescriptionResolver($labels);

        expect($labels->actionLabel('patient.appointment_reminders_updated'))->toBe('Appointment Reminders Updated')
            ->and($labels->actionLabel('reminder.skipped_patient_opted_out'))->not->toBe('Reminder Skipped Patient Opted Out');

        $make = fn (array $new) => new AuditLog([
            'action' => 'patient.appointment_reminders_updated',
            'entity_type' => Patient::class,
            'entity_id' => 12,
            'new_values' => $new,
        ]);

        expect($resolver->describe($make(['appointment_reminders_enabled' => false, 'source' => 'therapist']), 'Maya Haddad (Therapist)'))
            ->toBe('Maya Haddad (Therapist) turned off appointment reminders for Patient #12.')
            ->and($resolver->describe($make(['appointment_reminders_enabled' => true, 'source' => 'therapist']), 'Maya Haddad (Therapist)'))
            ->toBe('Maya Haddad (Therapist) turned on appointment reminders for Patient #12.')
            ->and($resolver->describe($make(['appointment_reminders_enabled' => false, 'source' => 'patient']), 'Rana Saleh (Patient)'))
            ->toBe('Patient #12 turned off their own appointment reminders.');

        $skip = new AuditLog(['action' => 'reminder.skipped_patient_opted_out', 'entity_type' => 'x', 'entity_id' => 1]);
        expect($resolver->describe($skip, 'System'))
            ->toBe('A reminder was not sent because the patient has appointment reminders turned off.');
    });
});
