<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

// ─── AuditLogService: optional no-actor parameter ──────────────────────────

it('keeps resolving the signed in user for existing callers', function (): void {
    $user = User::factory()->therapist()->create();
    $this->actingAs($user);

    $log = app(AuditLogService::class)->log('booking_settings.updated', newValues: ['enabled' => true], entityType: 'booking_settings', entityId: 1);

    expect($log->user_id)->toBe($user->id)->and($log->actor_type)->toBeNull();
});

it('stores a null user id with withoutActor even when someone is signed in', function (): void {
    $user = User::factory()->therapist()->create();
    $this->actingAs($user);

    $log = app(AuditLogService::class)->log(
        'booking_request.created',
        actorId: $user->id,
        entityType: 'booking_request',
        entityId: 1,
        actorType: AuditActorType::Patient,
        withoutActor: true,
    );

    expect($log->user_id)->toBeNull()->and($log->actor_type)->toBe(AuditActorType::Patient);
});

// ─── AppointmentService::create(): optional system actor ───────────────────

function sharedCreateData(?int $patientId, int $therapistId, int $locationId): CreateAppointmentData
{
    return new CreateAppointmentData(
        therapistId: $therapistId,
        patientId: $patientId,
        guestPatientName: null,
        date: now()->addDays(5)->toDateString(),
        time: '10:00',
        duration: 45,
        type: AppointmentType::FollowUp,
        injuryId: null,
        notes: null,
        locationType: AppointmentLocationType::Clinic,
        therapistLocationId: $locationId,
    );
}

it('records the therapist as actor for every existing caller of create()', function (): void {
    $profile = TherapistProfile::factory()->physicalTherapist()->create();
    $location = TherapistLocation::factory()->create(['therapist_profile_id' => $profile->id]);
    $patient = Patient::factory()->create(['therapist_id' => $profile->user_id]);
    $this->actingAs($profile->user);

    $appointment = app(AppointmentService::class)->create(sharedCreateData($patient->id, $profile->user_id, $location->id));

    $event = DB::table('appointment_status_events')->where('appointment_schedule_id', $appointment->id)->orderBy('id')->first();
    $audit = AuditLog::query()->where('action', 'appointment.location_type.set')->sole();

    expect($event->source)->toBe(AppointmentStatusSource::Therapist->value)
        ->and($event->actor_id)->toBe($profile->user_id)
        ->and($audit->user_id)->toBe($profile->user_id)
        ->and($audit->actor_type)->toBeNull();
});

it('records the system and no actor when create() is called by the system', function (): void {
    $profile = TherapistProfile::factory()->physicalTherapist()->create();
    $location = TherapistLocation::factory()->create(['therapist_profile_id' => $profile->id]);
    $patient = Patient::factory()->create(['therapist_id' => $profile->user_id]);
    $this->actingAs($profile->user);

    $appointment = app(AppointmentService::class)->create(sharedCreateData($patient->id, $profile->user_id, $location->id), bySystem: true);

    $event = DB::table('appointment_status_events')->where('appointment_schedule_id', $appointment->id)->orderBy('id')->first();
    $audit = AuditLog::query()->where('action', 'appointment.location_type.set')->sole();

    expect($event->source)->toBe(AppointmentStatusSource::System->value)
        ->and($event->actor_id)->toBeNull()
        ->and($audit->user_id)->toBeNull()
        ->and($audit->actor_type)->toBe(AuditActorType::System)
        ->and(AppointmentSchedule::query()->count())->toBe(1);
});

it('still aborts with 403 for a patient of another therapist when called by the system', function (): void {
    $profile = TherapistProfile::factory()->physicalTherapist()->create();
    $location = TherapistLocation::factory()->create(['therapist_profile_id' => $profile->id]);
    $foreign = Patient::factory()->create();

    expect(fn () => app(AppointmentService::class)->create(sharedCreateData($foreign->id, $profile->user_id, $location->id), bySystem: true))
        ->toThrow(HttpException::class);
});
