<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Patients\Models\Patient;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

// ─────────────────────────────────────────────────────────────────────────────
// Fixture helpers — local to this file, no shared state
// ─────────────────────────────────────────────────────────────────────────────

/**
 * @return array{TherapistProfile, User}
 */
function jobMakeTherapist(): array
{
    $user      = User::factory()->therapist()->create();
    $therapist = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return [$therapist, $user];
}

function jobMakePatient(TherapistProfile $therapist): Patient
{
    $patientUser = User::factory()->patient()->create();

    return Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);
}

/**
 * @param array<string, mixed> $overrides
 */
function jobMakeAppt(
    TherapistProfile $therapist,
    Patient $patient,
    array $overrides = [],
): AppointmentSchedule {
    return AppointmentSchedule::create(array_merge([
        'therapist_id' => $therapist->user_id,
        'patient_id'   => $patient->id,
        'date'         => '2026-06-01',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => AppointmentType::FollowUp->value,
        'status'       => AppointmentStatus::Scheduled->value,
    ], $overrides));
}

function jobCreateData(TherapistProfile $therapist, Patient $patient): CreateAppointmentData
{
    return new CreateAppointmentData(
        therapistId: $therapist->user_id,
        patientId:   $patient->id,
        guestPatientName: null,
        date:        '2026-06-15',
        time:        '14:30:00',
        duration:    60,
        type:        AppointmentType::Initial,
        injuryId:    null,
        notes:       null,
        locationType: AppointmentLocationType::Clinic,
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// (Schema-bridge removed — the legacy NOT NULL columns and misdirected FK that
// it patched were corrected by the 2026_05_26 update migration. Tests now run
// directly against the real schema.)
// ─────────────────────────────────────────────────────────────────────────────

// ═════════════════════════════════════════════════════════════════════════════
// Job structure
// ═════════════════════════════════════════════════════════════════════════════

describe('structure', function () {

    it('implements ShouldQueue', function () {
        $reflection = new ReflectionClass(CloseAppointmentAtEndTimeJob::class);

        expect($reflection->implementsInterface(ShouldQueue::class))->toBeTrue();
    });

    it('sets $tries to 1', function () {
        $job = new CloseAppointmentAtEndTimeJob(1, (string) Str::uuid());

        expect($job->tries)->toBe(1);
    });

    it('sets $timeout to 30', function () {
        $job = new CloseAppointmentAtEndTimeJob(1, (string) Str::uuid());

        expect($job->timeout)->toBe(30);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// handle() behavior — all variants exit cleanly without throwing
// ═════════════════════════════════════════════════════════════════════════════

describe('handle', function () {

    it('completes a scheduled appointment whose token still matches', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);
        $jobId       = (string) Str::uuid();

        $appt = jobMakeAppt($therapist, $patient);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => $jobId]);

        (new CloseAppointmentAtEndTimeJob($appt->id, $jobId))->handle(app(\App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction::class));

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Completed);
    });

    it('clears close_job_id to null after running', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);
        $jobId       = (string) Str::uuid();

        $appt = jobMakeAppt($therapist, $patient);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => $jobId]);

        (new CloseAppointmentAtEndTimeJob($appt->id, $jobId))->handle(app(\App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction::class));

        expect($appt->fresh()->close_job_id)->toBeNull();
    });

    it('exits silently when the appointment was deleted', function () {
        $job = new CloseAppointmentAtEndTimeJob(999999, (string) Str::uuid());

        expect(fn () => $job->handle(app(\App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction::class)))->not->toThrow(Throwable::class);
    });

    it('does not modify a cancelled appointment', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);
        $jobId       = (string) Str::uuid();

        $appt = jobMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Cancelled->value,
        ]);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => $jobId]);

        (new CloseAppointmentAtEndTimeJob($appt->id, $jobId))->handle(app(\App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction::class));

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Cancelled);
    });

    it('does not modify a missed appointment', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);
        $jobId       = (string) Str::uuid();

        $appt = jobMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => $jobId]);

        (new CloseAppointmentAtEndTimeJob($appt->id, $jobId))->handle(app(\App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction::class));

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Missed);
    });

    it('does not modify an already-completed appointment', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);
        $jobId       = (string) Str::uuid();

        $appt = jobMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => $jobId]);

        (new CloseAppointmentAtEndTimeJob($appt->id, $jobId))->handle(app(\App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction::class));

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Completed);
    });

    it('exits silently when the token no longer matches (superseded)', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);
        $staleJobId  = (string) Str::uuid();
        $freshJobId  = (string) Str::uuid();

        $appt = jobMakeAppt($therapist, $patient);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => $freshJobId]);

        (new CloseAppointmentAtEndTimeJob($appt->id, $staleJobId))->handle(app(\App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction::class));

        $fresh = $appt->fresh();
        expect($fresh->status)->toBe(AppointmentStatus::Scheduled)
            ->and($fresh->close_job_id)->toBe($freshJobId);
    });

});

// ═════════════════════════════════════════════════════════════════════════════
// Service integration — the wiring in AppointmentService
// ═════════════════════════════════════════════════════════════════════════════

describe('service integration', function () {

    beforeEach(function (): void {
        Queue::fake();
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0));

        $this->service = new AppointmentService(
            new AppointmentRepository(),
            app(AppointmentReminderService::class),
            app(AuditLogService::class),
            app(\App\Domains\Patients\Repositories\PatientRepository::class),
        );
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('create() dispatches CloseAppointmentAtEndTimeJob after saving', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);

        $appt = $this->service->create(jobCreateData($therapist, $patient));

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function ($job) use ($appt): bool {
            return $job->appointmentId === $appt->id;
        });
    });

    it('create() stores close_job_id on the appointment', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);

        $appt = $this->service->create(jobCreateData($therapist, $patient));

        expect($appt->close_job_id)->not->toBeNull()
            ->and($appt->close_job_id)->toBeString();
    });

    it('create() embeds the same token on the job as on the appointment row', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);

        $appt = $this->service->create(jobCreateData($therapist, $patient));

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function ($job) use ($appt): bool {
            return $job->jobId === $appt->close_job_id;
        });
    });

    it('update() supersedes the old job and dispatches a fresh one on reschedule', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);
        $oldToken    = (string) Str::uuid();

        $appt = jobMakeAppt($therapist, $patient, [
            'date' => '2026-06-01',
            'time' => '10:00:00',
        ]);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => $oldToken]);

        $this->service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date:          '2026-07-05',
                time:          '09:00:00',
                duration:      30,
                type:          AppointmentType::FollowUp,
                injuryId:      null,
                notes:         null,
                locationType:  AppointmentLocationType::Clinic,
            ),
            $therapist->user_id,
        );

        $fresh = $appt->fresh();
        expect($fresh->close_job_id)->not->toBeNull()
            ->and($fresh->close_job_id)->not->toBe($oldToken);

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function ($job) use ($appt, $fresh): bool {
            return $job->appointmentId === $appt->id
                && $job->jobId === $fresh->close_job_id;
        });
    });

    it('cancel() clears close_job_id', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);

        $appt = jobMakeAppt($therapist, $patient);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => (string) Str::uuid()]);

        $this->service->cancel($appt->id, $therapist->user_id);

        expect($appt->fresh()->close_job_id)->toBeNull();
    });

    it('markNoShow() clears close_job_id', function () {
        [$therapist] = jobMakeTherapist();
        $patient     = jobMakePatient($therapist);

        $appt = jobMakeAppt($therapist, $patient);
        AppointmentSchedule::query()
            ->whereKey($appt->id)
            ->update(['close_job_id' => (string) Str::uuid()]);

        $this->service->markNoShow($appt->id, $therapist->user_id);

        expect($appt->fresh()->close_job_id)->toBeNull();
    });
});
