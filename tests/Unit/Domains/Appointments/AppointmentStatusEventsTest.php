<?php

declare(strict_types=1);

use App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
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

function statusEventsAppointment(int $therapistId, Patient $patient, string $status, string $source = 'therapist'): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create([
        'therapist_id' => $therapistId,
        'patient_id' => $patient->id,
        'date' => '2026-06-20',
        'time' => '10:00:00',
        'duration' => 45,
        'status' => $status,
        'status_source' => $source,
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

it('records one therapist event per explicit status action', function (string $start, string $method, string $to): void {
    [$therapistId, $patient] = statusEventsFixture();
    $appointment = statusEventsAppointment($therapistId, $patient, $start);

    app(AppointmentService::class)->{$method}($appointment->id, $therapistId);

    expect(statusEventsFor($appointment->id))->toBe([
        ['from' => $start, 'to' => $to, 'source' => 'therapist', 'actor' => $therapistId],
    ])->and($appointment->fresh()->status_source)->toBe(AppointmentStatusSource::Therapist);
})->with([
    'complete' => ['scheduled', 'complete', 'completed'],
    'cancel' => ['scheduled', 'cancel', 'cancelled'],
    'markNoShow' => ['scheduled', 'markNoShow', 'missed'],
    'confirm' => ['cancelled', 'confirm', 'scheduled'],
    'revertToScheduled' => ['missed', 'revertToScheduled', 'scheduled'],
]);

it('records a system event when the end-time job auto-closes', function (): void {
    [$therapistId, $patient] = statusEventsFixture();
    $appointment = statusEventsAppointment($therapistId, $patient, 'scheduled');

    app(CloseAppointmentAtEndTimeAction::class)->execute($appointment->id, 'close-job-1');

    $fresh = $appointment->fresh();

    expect(statusEventsFor($appointment->id))->toBe([
        ['from' => 'scheduled', 'to' => 'completed', 'source' => 'system', 'actor' => null],
    ])
        ->and($fresh->status_source)->toBe(AppointmentStatusSource::System)
        ->and($fresh->isUnconfirmed())->toBeTrue()
        ->and($fresh->displayStatusLabel())->toBe('Unconfirmed')
        ->and($fresh->displayStatusValue())->toBe('unconfirmed');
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
    ])->and($appointment->fresh()->isUnconfirmed())->toBeTrue();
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
    ])->and($appointment->fresh()->status_source)->toBe(AppointmentStatusSource::Therapist);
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

it('keeps unconfirmed out of the display for therapist-completed and other statuses', function (): void {
    [$therapistId, $patient] = statusEventsFixture();

    $confirmed = statusEventsAppointment($therapistId, $patient, 'completed', 'therapist');
    $missed = statusEventsAppointment($therapistId, $patient, 'missed', 'system');

    expect($confirmed->fresh()->displayStatusLabel())->toBe('Completed')
        ->and($missed->fresh()->displayStatusLabel())->toBe('Missed')
        ->and($missed->fresh()->isUnconfirmed())->toBeFalse();
});
