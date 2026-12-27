<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Models\AppointmentStatusEvent;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * Regressions for the data integrity audit: status changes are checked again under the row lock,
 * and an appointment edit is one transaction.
 */
function integrityAppointment(array $overrides = []): AppointmentSchedule
{
    $therapistUser = User::factory()->therapist()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $therapistUser->id]);
    $patient = Patient::factory()->create([
        'user_id' => User::factory()->patient()->create()->id,
        'therapist_id' => $therapist->user_id,
    ]);

    // forceFill: close_job_id is not mass assignable.
    $appointment = new AppointmentSchedule;
    $appointment->forceFill(array_merge([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-06-01',
        'time' => '10:00:00',
        'timezone' => 'Asia/Beirut',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ], $overrides))->save();

    return $appointment;
}

function integrityService(AppointmentRepository $repository): AppointmentService
{
    return new AppointmentService(
        $repository,
        app(AppointmentReminderService::class),
        app(AuditLogService::class),
        app(PhysioPatientListRepository::class),
        app(AppointmentClock::class),
    );
}

/**
 * Hands the service the row as it was before a concurrent change: the service's own check passes on
 * this copy, as it would have when the other writer committed between that read and the lock.
 */
function staleReadRepository(AppointmentStatus $staleStatus): AppointmentRepository
{
    return new class($staleStatus) extends AppointmentRepository
    {
        public function __construct(private readonly AppointmentStatus $staleStatus)
        {
            parent::__construct();
        }

        public function findForTherapist(int $id, int $therapistId): ?AppointmentSchedule
        {
            $row = parent::findForTherapist($id, $therapistId);
            $row?->setAttribute('status', $this->staleStatus->value);

            return $row;
        }
    };
}

it('refuses a status change that the row no longer allows once it is locked', function (): void {
    // The auto close completed it after the therapist's screen read it as Scheduled.
    $appointment = integrityAppointment(['status' => AppointmentStatus::Completed->value]);
    $service = integrityService(staleReadRepository(AppointmentStatus::Scheduled));
    $eventsBefore = AppointmentStatusEvent::query()->where('appointment_schedule_id', $appointment->id)->count();

    expect(fn () => $service->complete((int) $appointment->id, (int) $appointment->therapist_id))
        ->toThrow(InvalidStatusTransitionException::class, 'Cannot transition appointment from completed to completed.');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Completed)
        ->and(AppointmentStatusEvent::query()->where('appointment_schedule_id', $appointment->id)->count())->toBe($eventsBefore);
});

it('keeps the close job when a cancel is refused under the lock', function (): void {
    $appointment = integrityAppointment([
        'status' => AppointmentStatus::Cancelled->value,
        'close_job_id' => 'close-job-1',
    ]);
    $service = integrityService(staleReadRepository(AppointmentStatus::Scheduled));

    expect(fn () => $service->cancel((int) $appointment->id, (int) $appointment->therapist_id))
        ->toThrow(InvalidStatusTransitionException::class);

    expect($appointment->fresh()->close_job_id)->toBe('close-job-1');
});

it('clears the close job in the same write as an allowed cancel', function (): void {
    $appointment = integrityAppointment(['close_job_id' => 'close-job-2']);
    expect($appointment->fresh()->close_job_id)->toBe('close-job-2');

    integrityService(new AppointmentRepository)->cancel((int) $appointment->id, (int) $appointment->therapist_id);

    $fresh = $appointment->fresh();
    expect($fresh->status)->toBe(AppointmentStatus::Cancelled)
        ->and($fresh->close_job_id)->toBeNull();
});

it('records the status event from the locked row in transitionStatus', function (): void {
    $appointment = integrityAppointment(['status' => AppointmentStatus::Missed->value]);

    (new AppointmentRepository)->transitionStatus(
        (int) $appointment->id,
        AppointmentStatus::Completed,
        AppointmentStatusSource::Therapist,
        (int) $appointment->therapist_id,
    );

    $event = AppointmentStatusEvent::query()
        ->where('appointment_schedule_id', $appointment->id)
        ->latest('id')
        ->first();

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($event?->from_status)->toBe(AppointmentStatus::Missed->value)
        ->and($event?->to_status)->toBe(AppointmentStatus::Completed->value);
});

it('rolls back the whole edit when a later step of update fails', function (): void {
    Queue::fake();

    $appointment = integrityAppointment([
        'date' => '2027-03-01',
        'time' => '10:00:00',
    ]);

    // Fails while arming the auto close, after the row, its audit rows and the status were written.
    $repository = new class extends AppointmentRepository
    {
        public function updateCloseJobId(int $id, ?string $jobId): void
        {
            if ($jobId !== null) {
                throw new RuntimeException('queue down');
            }

            parent::updateCloseJobId($id, $jobId);
        }
    };

    expect(fn () => integrityService($repository)->update(new UpdateAppointmentData(
        appointmentId: (int) $appointment->id,
        date: '2027-03-08',
        time: '11:00:00',
        duration: 60,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: 'moved',
        locationType: AppointmentLocationType::Clinic,
    ), (int) $appointment->therapist_id))->toThrow(RuntimeException::class, 'queue down');

    $fresh = $appointment->fresh();
    expect($fresh->date->format('Y-m-d'))->toBe('2027-03-01')
        ->and($fresh->duration)->toBe(45)
        ->and($fresh->notes)->toBeNull()
        ->and(AuditLog::query()
            ->where('action', AuditAction::AppointmentDatetimeChanged->value)
            ->where('entity_id', $appointment->id)
            ->count())->toBe(0);
});
