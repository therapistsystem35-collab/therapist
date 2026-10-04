<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Core\Audit\Presentation\ActivityPresenterRegistry;
use App\Core\Audit\Presentation\ActivityResolutionContext;
use App\Core\Audit\Services\SystemActivityAdminService;
use App\Core\Audit\Support\ActivityLabels;
use App\Core\Audit\Support\AuditActionCatalog;
use App\Domains\Users\Models\User;

/** Spec section 21: every booking audit event. */
const BOOKING_AUDIT_EVENTS = [
    'booking_request.created', 'booking_request.confirmed_direct', 'booking_request.accepted', 'booking_request.rejected',
    'booking_request.expired', 'booking_request.cancelled_by_patient', 'booking_request.voided', 'booking_request.purged',
    'booking_settings.updated', 'booking_link.slug_changed', 'booking_link.reset', 'booking_block.created', 'booking_block.deleted',
    'appointment.cancelled_by_patient', 'booking_strike.added', 'booking_strike.removed', 'booking_strike.reset',
    'booking_blocklist.added', 'booking_blocklist.removed',
];

function presentLog(AuditLog $log): array
{
    return app(ActivityPresenterRegistry::class)->present($log, ActivityResolutionContext::forPage(collect([$log]), app(ActivityEntityResolverRegistry::class)));
}

it('registers every section 21 event in the catalog, labels and presenter', function (string $action): void {
    expect(AuditActionCatalog::all())->toContain($action)
        ->and(app(ActivityPresenterRegistry::class)->registeredActions())->toContain($action)
        ->and(app(ActivityLabels::class)->actionLabel($action))->not->toBe('')->not->toContain('_');
})->with(BOOKING_AUDIT_EVENTS);

it('gives every section 21 event its own sentence, not the generic one', function (string $action): void {
    $log = new AuditLog(['action' => $action, 'entity_type' => 'booking_request', 'entity_id' => 7, 'new_values' => ['status' => 'x']]);

    $presented = presentLog($log);

    expect($presented['headline'])->not->toContain('recorded an update for')->not->toContain('_')->not->toMatch('/#\d+/')
        ->and($presented['badge_label'])->not->toBe('');
})->with(BOOKING_AUDIT_EVENTS);

it('shows a patient acting through a booking link as Patient, not as the system (spec 21.4)', function (): void {
    $patient = new AuditLog(['action' => 'booking_request.created', 'entity_type' => 'booking_request', 'entity_id' => 1, 'actor_type' => AuditActorType::Patient]);
    $system = new AuditLog(['action' => 'booking_request.expired', 'entity_type' => 'booking_request', 'entity_id' => 1, 'actor_type' => AuditActorType::System]);
    $legacy = new AuditLog(['action' => 'booking_request.expired', 'entity_type' => 'booking_request', 'entity_id' => 2]);

    expect(presentLog($patient)['actor_name'])->toBe('Patient')->and(presentLog($patient)['actor_role'])->toBe('Patient')
        ->and(presentLog($system)['actor_name'])->toBe('TheraLink (automatic)')
        ->and(presentLog($legacy)['actor_name'])->toBe('TheraLink (automatic)');
});

it('splits the System Activity actor filter into System and Patient', function (): void {
    $therapist = User::factory()->therapist()->create();
    $mk = fn (string $action, ?AuditActorType $type, ?int $userId) => AuditLog::query()->create([
        'user_id' => $userId, 'actor_type' => $type, 'action' => $action, 'entity_type' => 'booking_request', 'entity_id' => 1,
    ]);
    $patientLog = $mk('booking_request.created', AuditActorType::Patient, null);
    $systemLog = $mk('booking_request.expired', AuditActorType::System, null);
    $legacyLog = $mk('booking_settings.updated', null, null);
    $therapistLog = $mk('booking_request.rejected', AuditActorType::Therapist, $therapist->id);

    $ids = function (string $actor): array {
        $page = app(SystemActivityAdminService::class)->paginate(1, 50, null, 'all', 'all', $actor, 'all', 'all', null, null);

        return collect($page->items())->pluck('id')->sort()->values()->all();
    };

    expect($ids('patient'))->toBe([$patientLog->id])
        ->and($ids('system'))->toBe([$systemLog->id, $legacyLog->id])
        ->and($ids((string) $therapist->id))->toBe([$therapistLog->id]);
});

it('hides phone, hash, intake and identity fields of every booking event, whatever the payload holds', function (string $action): void {
    $log = new AuditLog([
        'action' => $action, 'entity_type' => 'booking_request', 'entity_id' => 9,
        'new_values' => [
            'status' => 'accepted', 'date' => '2026-11-04', 'phone' => '+96171123456', 'phone_e164' => '+96171123456', 'phone_hash' => str_repeat('a', 64),
            'full_name' => 'Rami Khoury', 'intake' => ['main_complaint' => 'Back'], 'main_complaint' => 'Back', 'medical_history' => 'Surgery',
            'allergies' => 'Penicillin', 'email' => 'rami@example.com', 'dob' => '1990-01-01', 'gender' => 'male', 'manage_token' => 'tok', 'token' => 'tok',
        ],
    ]);

    $json = json_encode(presentLog($log));

    foreach (['+96171123456', 'aaaaaaaa', 'Rami', 'Back', 'Surgery', 'Penicillin', 'rami@example.com', '1990-01-01', 'male', 'tok'] as $secret) {
        expect($json)->not->toContain($secret);
    }
})->with(BOOKING_AUDIT_EVENTS);

it('lists only approved detail fields for booking events', function (): void {
    $log = new AuditLog(['action' => 'booking_request.accepted', 'entity_type' => 'booking_request', 'entity_id' => 1, 'new_values' => ['status' => 'accepted', 'date' => '2026-11-04', 'start_time' => '10:00', 'duration_min' => 45, 'consent' => true]]);

    $labels = collect(presentLog($log)['details'])->pluck('label')->all();

    expect($labels)->not->toBeEmpty()->and(implode(' ', $labels))->not->toContain('Phone');
});
