<?php

declare(strict_types=1);

use App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Models\AppointmentStatusEvent;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;

/**
 * @return array{int, Patient}
 */
function statusEventsFixture(): array
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $patient = Patient::factory()->create(['therapist_id' => $user->id]);

    return [(int) $user->id, $patient];
}

function statusEventsAppointment(int $therapistId, Patient $patient, string $status, string $date = '2026-06-20'): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create([
        'therapist_id' => $therapistId,
        'patient_id' => $patient->id,
        'date' => $date,
        'time' => '10:00:00',
        'duration' => 45,
        'status' => $status,
        'close_job_id' => 'close-job-1',
    ]);
}

/**
 * @return list<array{from: string|null, to: string, source: string, actor: int|null}>
 */
function statusEventsFor(int $appointmentId): array
{
    return AppointmentStatusEvent::query()
        ->where('appointment_schedule_id', $appointmentId)
        ->orderBy('id')
        ->get()
        ->map(static fn (AppointmentStatusEvent $event): array => [
            'from' => $event->from_status,
            'to' => $event->to_status,
            'source' => $event->source->value,
            'actor' => $event->actor_id,
        ])
        ->all();
}

beforeEach(function (): void {
    Queue::fake();
    Carbon::setTestNow('2026-06-16 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('records one therapist event per explicit status action', function (string $start, string $method, string $to, string $date): void {
    [$therapistId, $patient] = statusEventsFixture();
    $appointment = statusEventsAppointment($therapistId, $patient, $start, $date);

    app(AppointmentService::class)->{$method}($appointment->id, $therapistId);

    expect(statusEventsFor($appointment->id))->toBe([
        ['from' => $start, 'to' => $to, 'source' => 'therapist', 'actor' => $therapistId],
    ]);
})->with([
    // Completed and Missed need a started appointment; the others use one still ahead.
    'complete' => ['scheduled', 'complete', 'completed', '2026-06-15'],
    'cancel' => ['scheduled', 'cancel', 'cancelled', '2026-06-20'],
    'markNoShow' => ['scheduled', 'markNoShow', 'missed', '2026-06-15'],
    'confirm' => ['cancelled', 'confirm', 'scheduled', '2026-06-20'],
    'revertToScheduled' => ['missed', 'revertToScheduled', 'scheduled', '2026-06-20'],
]);

it('records a system event when the end-time job auto-closes', function (): void {
    [$therapistId, $patient] = statusEventsFixture();
    $appointment = statusEventsAppointment($therapistId, $patient, 'scheduled');

    app(CloseAppointmentAtEndTimeAction::class)->execute($appointment->id, 'close-job-1');

    $fresh = $appointment->fresh();

    expect(statusEventsFor($appointment->id))->toBe([
        ['from' => 'scheduled', 'to' => 'completed', 'source' => 'system', 'actor' => null],
    ])
        ->and($fresh->displayStatusLabel())->toBe('Completed')
        ->and($fresh->displayStatusValue())->toBe('completed');
});

it('records the final status and a deleted event on hard delete', function (): void {
    [$therapistId, $patient] = statusEventsFixture();
    $appointment = statusEventsAppointment($therapistId, $patient, 'completed');

    app(AppointmentService::class)->delete($appointment->id, $therapistId);

    expect(AppointmentSchedule::query()->find($appointment->id))->toBeNull()
        ->and(statusEventsFor($appointment->id))->toBe([
            ['from' => 'completed', 'to' => AppointmentStatusEvent::DELETED, 'source' => 'therapist', 'actor' => $therapistId],
        ]);
});

it('records the initial status on create, then a system event for a past-dated booking', function (): void {
    [$therapistId, $patient] = statusEventsFixture();

    $appointment = app(AppointmentService::class)->create(new CreateAppointmentData(
        therapistId: $therapistId,
        patientId: $patient->id,
        guestPatientName: null,
        date: '2026-06-10',
        time: '09:00:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Private,
    ));

    expect(statusEventsFor($appointment->id))->toBe([
        ['from' => null, 'to' => 'scheduled', 'source' => 'therapist', 'actor' => $therapistId],
        ['from' => 'scheduled', 'to' => 'completed', 'source' => 'system', 'actor' => null],
    ])->and($appointment->fresh()->displayStatusLabel())->toBe('Completed');
});

it('records a therapist-sourced booking for a future appointment', function (): void {
    [$therapistId, $patient] = statusEventsFixture();

    $appointment = app(AppointmentService::class)->create(new CreateAppointmentData(
        therapistId: $therapistId,
        patientId: $patient->id,
        guestPatientName: null,
        date: '2026-06-25',
        time: '09:00:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Private,
    ));

    expect(statusEventsFor($appointment->id))->toBe([
        ['from' => null, 'to' => 'scheduled', 'source' => 'therapist', 'actor' => $therapistId],
    ]);
});

it('records a system event when an edit moves the appointment into the past', function (): void {
    [$therapistId, $patient] = statusEventsFixture();
    $appointment = statusEventsAppointment($therapistId, $patient, 'scheduled');

    app(AppointmentService::class)->update(new UpdateAppointmentData(
        appointmentId: $appointment->id,
        date: '2026-06-01',
        time: '09:00:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Private,
    ), $therapistId);

    expect(statusEventsFor($appointment->id))->toBe([
        ['from' => 'scheduled', 'to' => 'completed', 'source' => 'system', 'actor' => null],
    ])->and($appointment->fresh()->status)->toBe(AppointmentStatus::Completed);
});

it('displays the real status for completed and missed appointments', function (): void {
    [$therapistId, $patient] = statusEventsFixture();

    $confirmed = statusEventsAppointment($therapistId, $patient, 'completed');
    $missed = statusEventsAppointment($therapistId, $patient, 'missed');

    expect($confirmed->fresh()->displayStatusLabel())->toBe('Completed')
        ->and($confirmed->fresh()->displayStatusValue())->toBe('completed')
        ->and($missed->fresh()->displayStatusLabel())->toBe('Missed')
        ->and($missed->fresh()->displayStatusValue())->toBe('missed');
});
