<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| audit_logs.actor_type (T1 scope 6.9, spec 16.9.2, decision 10)
|--------------------------------------------------------------------------
|
| The column exists so a patient action is distinguishable from a system one;
| `user_id` alone cannot say that, because null means only "no users row".
| Existing callers must be completely unaffected.
|
*/

it('stores the actor type when one is passed', function (): void {
    $log = app(AuditLogService::class)->log(
        'booking_request.created',
        null,
        null,
        [],
        ['request_id' => 1],
        'BookingRequest',
        1,
        AuditActorType::Patient,
    );

    expect($log->fresh()->actor_type)->toBe(AuditActorType::Patient)
        ->and(DB::table('audit_logs')->where('id', $log->id)->value('actor_type'))->toBe('patient');
});

it('leaves actor_type null when not passed, so existing callers are unchanged', function (): void {
    $log = app(AuditLogService::class)->log('patient.created');

    expect($log->fresh()->actor_type)->toBeNull();
});

it('distinguishes a patient actor from a system actor even though both have no user id', function (): void {
    $patientLog = app(AuditLogService::class)->log(
        'booking_request.cancelled_by_patient', null, null, [], [], null, null, AuditActorType::Patient,
    );
    $systemLog = app(AuditLogService::class)->log(
        'booking_request.expired', null, null, [], [], null, null, AuditActorType::System,
    );

    expect($patientLog->fresh()->user_id)->toBeNull()
        ->and($systemLog->fresh()->user_id)->toBeNull()
        // Same null user_id, different actor kind — the whole point of the column.
        ->and($patientLog->fresh()->actor_type)->toBe(AuditActorType::Patient)
        ->and($systemLog->fresh()->actor_type)->toBe(AuditActorType::System);
});

it('records a therapist actor alongside the acting user id', function (): void {
    $therapist = User::factory()->therapist()->create();

    $log = app(AuditLogService::class)->log(
        'booking_request.accepted',
        null,
        (int) $therapist->id,
        [],
        [],
        null,
        null,
        AuditActorType::Therapist,
    );

    expect($log->fresh()->user_id)->toBe((int) $therapist->id)
        ->and($log->fresh()->actor_type)->toBe(AuditActorType::Therapist);
});

it('casts actor_type to the enum on an entity-scoped log', function (): void {
    $request = BookingRequest::factory()->create();

    $log = app(AuditLogService::class)->log(
        'booking_request.created',
        $request,
        null,
        [],
        [],
        null,
        null,
        AuditActorType::Patient,
    );

    $fresh = AuditLog::query()->findOrFail($log->id);

    expect($fresh->actor_type)->toBeInstanceOf(AuditActorType::class)
        ->and($fresh->entity_id)->toBe((int) $request->id);
});

it('covers the four documented actor kinds', function (): void {
    expect(AuditActorType::values())->toBe(['patient', 'therapist', 'system', 'admin']);
});
