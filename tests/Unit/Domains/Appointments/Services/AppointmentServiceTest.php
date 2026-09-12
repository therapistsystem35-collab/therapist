<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use App\Domains\Appointments\Exceptions\InvalidStatusTransitionException;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Jobs\CloseAppointmentAtEndTimeJob;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

// ─────────────────────────────────────────────────────────────────────────────
// Local fixture helpers — no globals, no shared state
// ─────────────────────────────────────────────────────────────────────────────

/**
 * @return array{TherapistProfile, User}
 */
function svcMakeTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);

    return [$therapist, $user];
}

function svcMakePatient(TherapistProfile $therapist): Patient
{
    $patientUser = User::factory()->patient()->create();

    return Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);
}

function svcMakeInjury(Patient $patient, User $therapistUser): Injury
{
    return Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapistUser->id,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function svcMakeAppt(
    TherapistProfile $therapist,
    Patient $patient,
    array $overrides = [],
): AppointmentSchedule {
    return AppointmentSchedule::create(array_merge([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-06-01',
        'time' => '10:00:00',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
    ], $overrides));
}

function svcCreateData(
    TherapistProfile $therapist,
    Patient $patient,
    ?int $injuryId = null,
    AppointmentLocationType $locationType = AppointmentLocationType::Clinic,
): CreateAppointmentData {
    return new CreateAppointmentData(
        therapistId: $therapist->user_id,
        patientId: $patient->id,
        guestPatientName: null,
        date: '2026-06-15',
        time: '14:30:00',
        duration: 60,
        type: AppointmentType::Initial,
        injuryId: $injuryId,
        notes: 'Bring x-ray',
        locationType: $locationType,
    );
}

function svcUpdateData(
    int $appointmentId,
    ?int $injuryId = null,
    AppointmentLocationType $locationType = AppointmentLocationType::Clinic,
): UpdateAppointmentData {
    return new UpdateAppointmentData(
        appointmentId: $appointmentId,
        date: '2026-07-01',
        time: '09:00:00',
        duration: 90,
        type: AppointmentType::ReAssessment,
        injuryId: $injuryId,
        notes: 'Updated notes',
        locationType: $locationType,
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// (Schema-bridge removed — the legacy NOT NULL columns and misdirected FK that
// it patched were corrected by the 2026_05_26 update migration. Tests now run
// directly against the real schema.)
// ─────────────────────────────────────────────────────────────────────────────

beforeEach(function () {
    $reminderService = Mockery::mock(IAppointmentReminderService::class);
    $reminderService->shouldIgnoreMissing();

    $auditLogService = Mockery::mock(IAuditLogService::class);
    $auditLogService->shouldReceive('log')->andReturn(new AuditLog)->byDefault();

    $this->service = new AppointmentService(
        new AppointmentRepository,
        $reminderService,
        $auditLogService,
        app(IPatientRepository::class),
    );
});

// ═════════════════════════════════════════════════════════════════════════════
// create
// ═════════════════════════════════════════════════════════════════════════════

describe('create', function () {

    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('creates successfully with valid data', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = $this->service->create(svcCreateData($therapist, $patient));

        expect($appt)->toBeInstanceOf(AppointmentSchedule::class)
            ->and($appt->therapist_id)->toBe($therapist->user_id)
            ->and($appt->patient_id)->toBe($patient->id)
            ->and($appt->date->format('Y-m-d'))->toBe('2026-06-15')
            ->and((string) $appt->time)->toStartWith('14:30')
            ->and($appt->duration)->toBe(60)
            ->and($appt->type)->toBe(AppointmentType::Initial)
            ->and($appt->notes)->toBe('Bring x-ray')
            ->and($appt->timezone)->toBe('Asia/Beirut');
    });

    it('captures the therapist practice zone on the new appointment row', function () {
        [$therapist] = svcMakeTherapist();
        $therapist->update(['timezone' => 'America/Toronto']);
        $patient = svcMakePatient($therapist);

        $appt = $this->service->create(svcCreateData($therapist, $patient));

        expect($appt->timezone)->toBe('America/Toronto');
    });

    it('aborts 403 when patient does not belong to therapist', function () {
        [$therapistA] = svcMakeTherapist();
        [$therapistB] = svcMakeTherapist();
        $patient = svcMakePatient($therapistA);

        expect(fn () => $this->service->create(svcCreateData($therapistB, $patient)))
            ->toThrow(HttpException::class);
    });

    it('aborts 403 when injury does not belong to patient', function () {
        [$therapist, $therapistUser] = svcMakeTherapist();
        $patientA = svcMakePatient($therapist);
        $patientB = svcMakePatient($therapist);

        $foreignInjury = svcMakeInjury($patientB, $therapistUser);

        expect(fn () => $this->service->create(svcCreateData($therapist, $patientA, $foreignInjury->id)))
            ->toThrow(HttpException::class);
    });

    it('accepts an injury that belongs to the patient', function () {
        [$therapist, $therapistUser] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $injury = svcMakeInjury($patient, $therapistUser);

        $appt = $this->service->create(svcCreateData($therapist, $patient, $injury->id));

        expect($appt->injury_id)->toBe($injury->id);
    });

    it('forces future appointments to scheduled on create', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = $this->service->create(svcCreateData($therapist, $patient));

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('marks past appointments completed immediately on create', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = $this->service->create(new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: $patient->id,
            guestPatientName: null,
            date: '2026-05-20',
            time: '10:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ));

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Completed);
    });

    it('auto-links create when guest name exactly matches one owned patient', function (): void {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $patient->user->update([
            'first_name' => 'Hsen',
            'middle_name' => null,
            'last_name' => 'Najdi',
        ]);

        $appt = $this->service->create(new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: null,
            guestPatientName: 'hsen najdi',
            date: '2026-07-01',
            time: '09:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        ));

        expect($appt->patient_id)->toBe($patient->id)
            ->and($appt->guest_patient_name)->toBeNull();
    });

    it('rejects create when a typed guest name matches more than one owned patient', function (): void {
        [$therapist] = svcMakeTherapist();

        foreach (range(1, 2) as $unused) {
            $patientUser = User::factory()->patient()->create([
                'first_name' => 'Sam',
                'middle_name' => null,
                'last_name' => 'Lee',
            ]);
            Patient::factory()->create([
                'user_id' => $patientUser->id,
                'therapist_id' => $therapist->user_id,
            ]);
        }

        expect(fn () => $this->service->create(new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: null,
            guestPatientName: 'Sam Lee',
            date: '2026-07-01',
            time: '09:00:00',
            duration: 45,
            type: AppointmentType::FollowUp,
            injuryId: null,
            notes: null,
            locationType: AppointmentLocationType::Clinic,
        )))->toThrow(
            InvalidAppointmentDataException::class,
            'Multiple patients named “Sam Lee”. Select one from the list instead of typing the name.',
        );
    });

    it('creates a walk-in appointment with guest_patient_name and no patient_id', function () {
        [$therapist] = svcMakeTherapist();

        $appt = $this->service->create(new CreateAppointmentData(
            therapistId: $therapist->user_id,
            patientId: null,
            guestPatientName: 'Walk-In Patient',
            date: '2026-06-15',
            time: '10:30:00',
            duration: 35,
            type: AppointmentType::Initial,
            injuryId: null,
            notes: 'First visit',
            locationType: AppointmentLocationType::Clinic,
        ));

        expect($appt->patient_id)->toBeNull()
            ->and($appt->guest_patient_name)->toBe('Walk-In Patient')
            ->and($appt->duration)->toBe(35);
    });

    it('defaults to a clinic location_type', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = $this->service->create(svcCreateData($therapist, $patient));

        expect($appt->location_type)->toBe(AppointmentLocationType::Clinic);
    });

    it('persists an explicit private location_type', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = $this->service->create(
            svcCreateData($therapist, $patient, locationType: AppointmentLocationType::Private),
        );

        expect($appt->location_type)->toBe(AppointmentLocationType::Private);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// update
// ═════════════════════════════════════════════════════════════════════════════

describe('update', function () {

    it('updates successfully with valid data', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->date->format('Y-m-d'))->toBe('2026-07-01')
            ->and((string) $updated->time)->toStartWith('09:00')
            ->and($updated->duration)->toBe(90)
            ->and($updated->type)->toBe(AppointmentType::ReAssessment)
            ->and($updated->notes)->toBe('Updated notes');
    });

    it('preserves the captured timezone when rescheduling', function () {
        [$therapist] = svcMakeTherapist();
        $therapist->update(['timezone' => 'Europe/London']);
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, ['timezone' => 'America/Toronto']);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->timezone)->toBe('America/Toronto')
            ->and($updated->date->format('Y-m-d'))->toBe('2026-07-01')
            ->and((string) $updated->time)->toStartWith('09:00');
    });

    it('aborts 403 when appointment belongs to another therapist', function () {
        [$therapistA] = svcMakeTherapist();
        [$therapistB] = svcMakeTherapist();
        $patient = svcMakePatient($therapistA);
        $appt = svcMakeAppt($therapistA, $patient);

        expect(fn () => $this->service->update(svcUpdateData($appt->id), $therapistB->id))
            ->toThrow(HttpException::class);
    });

    // ── Terminal status no longer blocks edits ────────────────────────────
    // The service intentionally lets the therapist correct date/time/notes/
    // type on any appointment, including completed/cancelled/missed rows —
    // record correction is part of normal record-keeping.

    it('allows editing a completed appointment (date/time/type/notes only)', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->date->format('Y-m-d'))->toBe('2026-07-01')
            ->and($updated->status)->toBe(AppointmentStatus::Completed);
    });

    it('allows editing a cancelled appointment', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->status)->toBe(AppointmentStatus::Cancelled)
            ->and($updated->duration)->toBe(90);
    });

    it('allows editing a missed appointment', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->status)->toBe(AppointmentStatus::Missed)
            ->and($updated->notes)->toBe('Updated notes');
    });

    it('aborts 403 when the new injury does not belong to the patient', function () {
        [$therapist, $therapistUser] = svcMakeTherapist();
        $patientA = svcMakePatient($therapist);
        $patientB = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patientA);

        $foreignInjury = svcMakeInjury($patientB, $therapistUser);

        expect(fn () => $this->service->update(
            svcUpdateData($appt->id, $foreignInjury->id),
            $therapist->user_id,
        ))->toThrow(HttpException::class);
    });

    it('does not change patient_id on update unless updatePatient is set', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->patient_id)->toBe($patient->id);
    });

    it('reassigns the patient when updatePatient is set', function () {
        [$therapist] = svcMakeTherapist();
        $patientA = svcMakePatient($therapist);
        $patientB = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patientA);

        $updated = $this->service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-07-01',
                time: '09:00:00',
                duration: 90,
                type: AppointmentType::ReAssessment,
                injuryId: null,
                notes: 'Updated notes',
                locationType: AppointmentLocationType::Clinic,
                updatePatient: true,
                patientId: $patientB->id,
            ),
            $therapist->user_id,
        );

        expect($updated->patient_id)->toBe($patientB->id)
            ->and($updated->guest_patient_name)->toBeNull();
    });

    it('converts a registered booking to a walk-in when updatePatient is set', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $updated = $this->service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-07-01',
                time: '09:00:00',
                duration: 90,
                type: AppointmentType::ReAssessment,
                injuryId: null,
                notes: 'Updated notes',
                locationType: AppointmentLocationType::Clinic,
                updatePatient: true,
                patientId: null,
                guestPatientName: 'Walk-In Guest',
            ),
            $therapist->user_id,
        );

        expect($updated->patient_id)->toBeNull()
            ->and($updated->guest_patient_name)->toBe('Walk-In Guest');
    });

    it('aborts 403 when reassigning to another therapist patient', function () {
        [$therapistA] = svcMakeTherapist();
        [$therapistB] = svcMakeTherapist();
        $patientA = svcMakePatient($therapistA);
        $foreign = svcMakePatient($therapistB);
        $appt = svcMakeAppt($therapistA, $patientA);

        expect(fn () => $this->service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-07-01',
                time: '09:00:00',
                duration: 90,
                type: AppointmentType::ReAssessment,
                injuryId: null,
                notes: 'Updated notes',
                locationType: AppointmentLocationType::Clinic,
                updatePatient: true,
                patientId: $foreign->id,
            ),
            $therapistA->user_id,
        ))->toThrow(HttpException::class);
    });

    it('unlinks injury when the patient is reassigned', function () {
        [$therapist, $therapistUser] = svcMakeTherapist();
        $patientA = svcMakePatient($therapist);
        $patientB = svcMakePatient($therapist);
        $injury = svcMakeInjury($patientA, $therapistUser);
        $appt = svcMakeAppt($therapist, $patientA, [
            'injury_id' => $injury->id,
        ]);

        $updated = $this->service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-07-01',
                time: '09:00:00',
                duration: 90,
                type: AppointmentType::ReAssessment,
                injuryId: $injury->id,
                notes: 'Updated notes',
                locationType: AppointmentLocationType::Clinic,
                updatePatient: true,
                patientId: $patientB->id,
            ),
            $therapist->user_id,
        );

        expect($updated->patient_id)->toBe($patientB->id)
            ->and($updated->injury_id)->toBeNull();
    });

    it('does not change status on update', function () {
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 10, 0, 0));

        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Scheduled->value,
        ]);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->status)->toBe(AppointmentStatus::Scheduled);

        Carbon::setTestNow();
    });

    it('updates location_type from clinic to private', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);

        $updated = $this->service->update(
            svcUpdateData($appt->id, locationType: AppointmentLocationType::Private),
            $therapist->user_id,
        );

        expect($updated->location_type)->toBe(AppointmentLocationType::Private);
    });

    it('updates location_type from private to clinic', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        $updated = $this->service->update(
            svcUpdateData($appt->id, locationType: AppointmentLocationType::Clinic),
            $therapist->user_id,
        );

        expect($updated->location_type)->toBe(AppointmentLocationType::Clinic);
    });

    it('leaves location_type unchanged when the same value is submitted', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        $updated = $this->service->update(
            svcUpdateData($appt->id, locationType: AppointmentLocationType::Private),
            $therapist->user_id,
        );

        expect($updated->location_type)->toBe(AppointmentLocationType::Private);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// complete
// ═════════════════════════════════════════════════════════════════════════════

describe('complete', function () {

    it('transitions scheduled → completed successfully', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $this->service->complete($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Completed);
    });

    it('aborts 403 when appointment belongs to another therapist', function () {
        [$therapistA] = svcMakeTherapist();
        [$therapistB] = svcMakeTherapist();
        $patient = svcMakePatient($therapistA);
        $appt = svcMakeAppt($therapistA, $patient);

        expect(fn () => $this->service->complete($appt->id, $therapistB->id))
            ->toThrow(HttpException::class);
    });

    it('throws InvalidStatusTransitionException when already completed', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        expect(fn () => $this->service->complete($appt->id, $therapist->user_id))
            ->toThrow(InvalidStatusTransitionException::class);
    });

    it('allows transitioning cancelled → completed', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        $this->service->complete($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Completed);
    });

    it('allows transitioning missed → completed', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);

        $this->service->complete($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Completed);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// cancel
// ═════════════════════════════════════════════════════════════════════════════

describe('cancel', function () {

    it('transitions scheduled → cancelled successfully', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $this->service->cancel($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Cancelled);
    });

    it('allows transitioning completed → cancelled (Round 2 reversibility)', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        $this->service->cancel($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Cancelled);
    });

    it('allows transitioning missed → cancelled', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);

        $this->service->cancel($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Cancelled);
    });

    it('throws InvalidStatusTransitionException when already cancelled', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        expect(fn () => $this->service->cancel($appt->id, $therapist->user_id))
            ->toThrow(InvalidStatusTransitionException::class);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// markNoShow
// ═════════════════════════════════════════════════════════════════════════════

describe('markNoShow', function () {

    it('transitions scheduled → missed successfully', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $this->service->markNoShow($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Missed);
    });

    // ── Round 2: Completed → Missed is also a legal correction ──────────────
    it('allows transitioning completed → missed (Round 2 reversibility)', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        $this->service->markNoShow($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Missed);
    });

    it('throws InvalidStatusTransitionException when already missed', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);

        expect(fn () => $this->service->markNoShow($appt->id, $therapist->user_id))
            ->toThrow(InvalidStatusTransitionException::class);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// revertToScheduled — Round 2 reversibility path
// ═════════════════════════════════════════════════════════════════════════════
// The therapist can pull a Completed/Cancelled/Missed appointment back to
// Scheduled when the previous status was a mistake. The service re-arms the
// auto-close job because the appointment is once again active.

describe('revertToScheduled', function () {

    beforeEach(function (): void {
        // Appointments default to 2026-06-01 10:00. Freeze "now" before that
        // window so success paths are not rejected as already-closed.
        Carbon::setTestNow(Carbon::create(2026, 5, 15, 12, 0, 0));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('transitions completed → scheduled successfully', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        $this->service->revertToScheduled($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('transitions cancelled → scheduled successfully', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        $this->service->revertToScheduled($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('transitions missed → scheduled successfully', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);

        $this->service->revertToScheduled($appt->id, $therapist->user_id);

        expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });

    it('throws InvalidStatusTransitionException when already scheduled', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        expect(fn () => $this->service->revertToScheduled($appt->id, $therapist->user_id))
            ->toThrow(InvalidStatusTransitionException::class);
    });

    it('throws InvalidStatusTransitionException when the appointment window has already closed', function () {
        Carbon::setTestNow(Carbon::create(2026, 6, 2, 12, 0, 0));

        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        expect(fn () => $this->service->revertToScheduled($appt->id, $therapist->user_id))
            ->toThrow(InvalidStatusTransitionException::class);
    });

    it('aborts 403 when appointment belongs to another therapist', function () {
        [$therapistA] = svcMakeTherapist();
        [$therapistB] = svcMakeTherapist();
        $patient = svcMakePatient($therapistA);
        $appt = svcMakeAppt($therapistA, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        expect(fn () => $this->service->revertToScheduled($appt->id, $therapistB->id))
            ->toThrow(HttpException::class);
    });

    it('re-arms the auto-close job when reverting a completed appointment', function () {
        Queue::fake();

        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        $this->service->revertToScheduled($appt->id, $therapist->user_id);

        // A fresh close_job_id is written and the queue receives a job
        // that carries the new token — proving the service did NOT just
        // flip the status and walk away.
        $fresh = $appt->fresh();
        expect($fresh->status)->toBe(AppointmentStatus::Scheduled)
            ->and($fresh->close_job_id)->not->toBeNull();

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function (CloseAppointmentAtEndTimeJob $job) use ($fresh): bool {
            return $job->jobId === $fresh->close_job_id
                && $job->appointmentId === $fresh->id;
        });
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// delete
// ═════════════════════════════════════════════════════════════════════════════
// The therapist has full delete authority on any appointment they own —
// clinical history correction is part of normal record-keeping. Status is
// intentionally NOT used as a guard; only ownership is enforced.

describe('delete', function () {

    it('deletes a scheduled appointment', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $this->service->delete($appt->id, $therapist->user_id);

        expect(AppointmentSchedule::query()->find($appt->id))->toBeNull();
    });

    it('deletes a cancelled appointment', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        $this->service->delete($appt->id, $therapist->user_id);

        expect(AppointmentSchedule::query()->find($appt->id))->toBeNull();
    });

    it('deletes a completed appointment', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
        ]);

        $this->service->delete($appt->id, $therapist->user_id);

        expect(AppointmentSchedule::query()->find($appt->id))->toBeNull();
    });

    it('deletes a missed appointment', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);

        $this->service->delete($appt->id, $therapist->user_id);

        expect(AppointmentSchedule::query()->find($appt->id))->toBeNull();
    });

    it('aborts 403 when appointment belongs to another therapist', function () {
        [$therapistA] = svcMakeTherapist();
        [$therapistB] = svcMakeTherapist();
        $patient = svcMakePatient($therapistA);
        $appt = svcMakeAppt($therapistA, $patient);

        expect(fn () => $this->service->delete($appt->id, $therapistB->id))
            ->toThrow(HttpException::class);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// linkSession
// ═════════════════════════════════════════════════════════════════════════════

describe('linkSession', function () {

    it('links session to a completed appointment', function () {
        [$therapist, $therapistUser] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $injury = svcMakeInjury($patient, $therapistUser);

        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
            'injury_id' => $injury->id,
        ]);

        $session = WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $therapistUser->id,
        ]);

        $this->service->linkSession($appt->id, $session->id, $therapist->user_id);

        expect($appt->fresh()->workout_session_id)->toBe($session->id);
    });

    it('throws InvalidStatusTransitionException when appointment is not completed', function () {
        [$therapist, $therapistUser] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $injury = svcMakeInjury($patient, $therapistUser);

        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Scheduled->value,
            'injury_id' => $injury->id,
        ]);

        $session = WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $therapistUser->id,
        ]);

        expect(fn () => $this->service->linkSession($appt->id, $session->id, $therapist->user_id))
            ->toThrow(InvalidStatusTransitionException::class);

        expect($appt->fresh()->workout_session_id)->toBeNull();
    });

    it('aborts 403 when session belongs to a different patient', function () {
        [$therapist, $therapistUser] = svcMakeTherapist();
        $patientA = svcMakePatient($therapist);
        $patientB = svcMakePatient($therapist);

        $injuryA = svcMakeInjury($patientA, $therapistUser);
        $injuryB = svcMakeInjury($patientB, $therapistUser);

        $appt = svcMakeAppt($therapist, $patientA, [
            'status' => AppointmentStatus::Completed->value,
            'injury_id' => $injuryA->id,
        ]);

        $foreignSession = WorkoutSession::factory()->create([
            'injury_id' => $injuryB->id,
            'therapist_id' => $therapistUser->id,
        ]);

        expect(fn () => $this->service->linkSession($appt->id, $foreignSession->id, $therapist->user_id))
            ->toThrow(HttpException::class);

        expect($appt->fresh()->workout_session_id)->toBeNull();
    });

    it('aborts 403 when appointment belongs to another therapist', function () {
        [$therapistA, $therapistAUser] = svcMakeTherapist();
        [$therapistB] = svcMakeTherapist();
        $patient = svcMakePatient($therapistA);
        $injury = svcMakeInjury($patient, $therapistAUser);

        $appt = svcMakeAppt($therapistA, $patient, [
            'status' => AppointmentStatus::Completed->value,
            'injury_id' => $injury->id,
        ]);

        $session = WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $therapistAUser->id,
        ]);

        expect(fn () => $this->service->linkSession($appt->id, $session->id, $therapistB->id))
            ->toThrow(HttpException::class);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// Job dispatch — every mutation that changes when the appointment ends must
// reschedule the auto-close job; every mutation that leaves it in a terminal
// state must clear the close_job_id pointer.
// ═════════════════════════════════════════════════════════════════════════════

describe('job dispatch', function () {

    beforeEach(function (): void {
        Queue::fake();
        // Appointment end is 15:30 on 2026-06-15 — freeze morning so delay targets end time, not now().
        Carbon::setTestNow(Carbon::create(2026, 6, 15, 10, 0, 0));
    });

    it('create() dispatches CloseAppointmentAtEndTimeJob carrying the appointment id', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = $this->service->create(svcCreateData($therapist, $patient));

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function (CloseAppointmentAtEndTimeJob $job) use ($appt): bool {
            return $job->appointmentId === $appt->id;
        });
    });

    it('create() dispatches with a delay that matches the appointment end time', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        // Future appointment: end time = 2026-06-15 14:30 + 60 minutes = 15:30
        $appt = $this->service->create(svcCreateData($therapist, $patient));
        $expectedEnd = Carbon::parse('2026-06-15 15:30:00');

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function (CloseAppointmentAtEndTimeJob $job) use ($expectedEnd): bool {
            return $job->delay instanceof Carbon
                && $job->delay->equalTo($expectedEnd);
        });
    });

    it('create() stores close_job_id on the appointment after dispatching the job', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = $this->service->create(svcCreateData($therapist, $patient));

        expect($appt->close_job_id)->not->toBeNull()
            ->and($appt->close_job_id)->toBeString();
    });

    it('update() supersedes the old close_job_id when the date changes', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $oldToken = (string) Str::uuid();

        $appt = svcMakeAppt($therapist, $patient, [
            'date' => '2026-06-01',
            'time' => '10:00:00',
        ]);
        AppointmentSchedule::query()->whereKey($appt->id)->update(['close_job_id' => $oldToken]);

        $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        $fresh = $appt->fresh();
        expect($fresh->close_job_id)->not->toBeNull()
            ->and($fresh->close_job_id)->not->toBe($oldToken);

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function (CloseAppointmentAtEndTimeJob $job) use ($fresh): bool {
            return $job->jobId === $fresh->close_job_id;
        });
    });

    it('update() supersedes the old close_job_id when only the time changes', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $oldToken = (string) Str::uuid();

        $appt = svcMakeAppt($therapist, $patient, [
            'date' => '2026-07-01',
            'time' => '10:00:00',
        ]);
        AppointmentSchedule::query()->whereKey($appt->id)->update(['close_job_id' => $oldToken]);

        // Same date as the existing row, different time.
        $this->service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-07-01',
                time: '16:00:00',
                duration: 45,
                type: AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Clinic,
            ),
            $therapist->user_id,
        );

        $fresh = $appt->fresh();
        expect($fresh->close_job_id)->not->toBeNull()
            ->and($fresh->close_job_id)->not->toBe($oldToken);

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function (CloseAppointmentAtEndTimeJob $job) use ($fresh): bool {
            return $job->jobId === $fresh->close_job_id;
        });
    });

    it('update() dispatches the new job with the delay computed from the new end time', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = svcMakeAppt($therapist, $patient, [
            'date' => '2026-06-01',
            'time' => '10:00:00',
        ]);

        // svcUpdateData reschedules to 2026-07-01 09:00 for 90 min → end = 10:30
        $this->service->update(svcUpdateData($appt->id), $therapist->user_id);
        $expectedEnd = Carbon::parse('2026-07-01 10:30:00');

        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class, function (CloseAppointmentAtEndTimeJob $job) use ($expectedEnd): bool {
            return $job->delay instanceof Carbon
                && $job->delay->equalTo($expectedEnd);
        });
    });

    it('cancel() clears close_job_id to null and dispatches no new job', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = svcMakeAppt($therapist, $patient);
        AppointmentSchedule::query()->whereKey($appt->id)->update(['close_job_id' => (string) Str::uuid()]);

        $this->service->cancel($appt->id, $therapist->user_id);

        expect($appt->fresh()->close_job_id)->toBeNull();
        Queue::assertNotPushed(CloseAppointmentAtEndTimeJob::class);
    });

    it('markNoShow() clears close_job_id to null and dispatches no new job', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = svcMakeAppt($therapist, $patient);
        AppointmentSchedule::query()->whereKey($appt->id)->update(['close_job_id' => (string) Str::uuid()]);

        $this->service->markNoShow($appt->id, $therapist->user_id);

        expect($appt->fresh()->close_job_id)->toBeNull();
        Queue::assertNotPushed(CloseAppointmentAtEndTimeJob::class);
    });

    it('complete() does not touch close_job_id — the job that fired clears it itself', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $token = (string) Str::uuid();

        $appt = svcMakeAppt($therapist, $patient);
        AppointmentSchedule::query()->whereKey($appt->id)->update(['close_job_id' => $token]);

        $this->service->complete($appt->id, $therapist->user_id);

        expect($appt->fresh()->close_job_id)->toBe($token);
        Queue::assertNotPushed(CloseAppointmentAtEndTimeJob::class);
    });

    it('update() on a cancelled appointment preserves cancelled and does NOT re-arm close job', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->status)->toBe(AppointmentStatus::Cancelled);
        Queue::assertNotPushed(CloseAppointmentAtEndTimeJob::class);
    });

    it('update() on a missed appointment preserves missed and does NOT re-arm close job', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Missed->value,
        ]);

        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->status)->toBe(AppointmentStatus::Missed);
        Queue::assertNotPushed(CloseAppointmentAtEndTimeJob::class);
    });

    it('update() moving a completed appointment into the future reopens it as scheduled', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Completed->value,
            'date' => '2026-06-01',
            'time' => '09:00:00',
        ]);

        // svcUpdateData → 2026-07-01 (future relative to test now 2026-06-15)
        $updated = $this->service->update(svcUpdateData($appt->id), $therapist->user_id);

        expect($updated->status)->toBe(AppointmentStatus::Scheduled);
        Queue::assertPushed(CloseAppointmentAtEndTimeJob::class);
    });

    it('update() moving a scheduled appointment into the past marks it completed', function () {
        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $appt = svcMakeAppt($therapist, $patient, [
            'status' => AppointmentStatus::Scheduled->value,
            'date' => '2026-07-01',
            'time' => '09:00:00',
        ]);

        $updated = $this->service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-06-01',
                time: '09:00:00',
                duration: 45,
                type: AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Clinic,
            ),
            $therapist->user_id,
        );

        expect($updated->status)->toBe(AppointmentStatus::Completed);
        Queue::assertNotPushed(CloseAppointmentAtEndTimeJob::class);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// location_type audit logging — routed exclusively through IAuditLogService,
// never an inline AuditLog::create().
// ═════════════════════════════════════════════════════════════════════════════

describe('location_type audit logging', function () {

    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('logs appointment.location_type.set once on create', function () {
        $reminderService = Mockery::mock(IAppointmentReminderService::class);
        $reminderService->shouldIgnoreMissing();

        $auditLogService = Mockery::mock(IAuditLogService::class);
        $auditLogService->shouldReceive('log')
            ->once()
            ->withArgs(function (
                string $action,
                $target,
                $actorId,
                array $oldValues,
                array $newValues,
            ): bool {
                return $action === 'appointment.location_type.set'
                    && $target instanceof AppointmentSchedule
                    && $oldValues === []
                    && $newValues === ['location_type' => 'private'];
            })
            ->andReturn(new AuditLog);

        $service = new AppointmentService(
            new AppointmentRepository,
            $reminderService,
            $auditLogService,
            app(IPatientRepository::class),
        );

        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);

        $service->create(svcCreateData($therapist, $patient, locationType: AppointmentLocationType::Private));
    });

    it('logs appointment.location_type.changed when location_type actually changes', function () {
        $reminderService = Mockery::mock(IAppointmentReminderService::class);
        $reminderService->shouldIgnoreMissing();

        $auditLogService = Mockery::mock(IAuditLogService::class);
        $auditLogService->shouldReceive('log')
            ->once()
            ->withArgs(function (
                string $action,
                $target,
                $actorId,
                array $oldValues,
                array $newValues,
            ): bool {
                return $action === 'appointment.location_type.changed'
                    && $oldValues === ['location_type' => 'clinic']
                    && $newValues === ['location_type' => 'private'];
            })
            ->andReturn(new AuditLog);

        $service = new AppointmentService(
            new AppointmentRepository,
            $reminderService,
            $auditLogService,
            app(IPatientRepository::class),
        );

        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'location_type' => AppointmentLocationType::Clinic->value,
        ]);

        $service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-06-01',
                time: '10:00:00',
                duration: 45,
                type: AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Private,
            ),
            $therapist->user_id,
        );
    });

    it('does not log when location_type is unchanged on update', function () {
        $reminderService = Mockery::mock(IAppointmentReminderService::class);
        $reminderService->shouldIgnoreMissing();

        $auditLogService = Mockery::mock(IAuditLogService::class);
        $auditLogService->shouldNotReceive('log');

        $service = new AppointmentService(
            new AppointmentRepository,
            $reminderService,
            $auditLogService,
            app(IPatientRepository::class),
        );

        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient, [
            'location_type' => AppointmentLocationType::Private->value,
        ]);

        $service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-06-01',
                time: '10:00:00',
                duration: 45,
                type: AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Private,
            ),
            $therapist->user_id,
        );
    });
});

describe('datetime audit logging', function () {

    beforeEach(function (): void {
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 10, 0, 0));
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('logs appointment.datetime.changed when date or time changes', function () {
        $reminderService = Mockery::mock(IAppointmentReminderService::class);
        $reminderService->shouldIgnoreMissing();

        $auditLogService = Mockery::mock(IAuditLogService::class);
        $auditLogService->shouldReceive('log')
            ->once()
            ->withArgs(function (
                string $action,
                $target,
                $actorId,
                array $oldValues,
                array $newValues,
            ): bool {
                return $action === 'appointment.datetime.changed'
                    && $oldValues === ['date' => '2026-06-01', 'time' => '10:00:00']
                    && $newValues === ['date' => '2026-07-01', 'time' => '09:00:00'];
            })
            ->andReturn(new AuditLog);

        $service = new AppointmentService(
            new AppointmentRepository,
            $reminderService,
            $auditLogService,
            app(IPatientRepository::class),
        );

        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $service->update(svcUpdateData($appt->id), $therapist->user_id);
    });

    it('does not log appointment.datetime.changed when date and time are unchanged', function () {
        $reminderService = Mockery::mock(IAppointmentReminderService::class);
        $reminderService->shouldIgnoreMissing();

        $auditLogService = Mockery::mock(IAuditLogService::class);
        $auditLogService->shouldNotReceive('log');

        $service = new AppointmentService(
            new AppointmentRepository,
            $reminderService,
            $auditLogService,
            app(IPatientRepository::class),
        );

        [$therapist] = svcMakeTherapist();
        $patient = svcMakePatient($therapist);
        $appt = svcMakeAppt($therapist, $patient);

        $service->update(
            new UpdateAppointmentData(
                appointmentId: $appt->id,
                date: '2026-06-01',
                time: '10:00:00',
                duration: 90,
                type: AppointmentType::ReAssessment,
                injuryId: null,
                notes: 'Notes only',
                locationType: AppointmentLocationType::Clinic,
            ),
            $therapist->user_id,
        );
    });
});
