<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\SystemActivityAdminService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('keeps a soft-deleted actor name and marks it deleted', function (): void {
    $actor = User::factory()->therapist()->create(['first_name' => 'Dana', 'middle_name' => null, 'last_name' => 'Stone']);
    $log = AuditLog::query()->create([
        'user_id' => $actor->id,
        'action' => 'admin.analytics_exported',
        'entity_type' => 'admin_analytics',
        'entity_id' => null,
        'new_values' => ['format' => 'csv'],
    ]);
    $actor->delete();

    $row = app(SystemActivityAdminService::class)->findPresented($log->id);

    expect($row['actor'])->toBe('Dana Stone (deleted)')
        ->and($row['description'])->toContain('Dana Stone (deleted)')
        ->and($row['description'])->not->toContain('TheraLink');
});

it('resolves a soft-deleted subject by name and marks it deleted', function (): void {
    $user = User::factory()->patient()->create(['first_name' => 'Rana', 'middle_name' => null, 'last_name' => 'Haddad']);
    $patient = Patient::factory()->create(['user_id' => $user->id]);
    $log = AuditLog::query()->create([
        'user_id' => null,
        'action' => 'patient.reports_access_auto_approved',
        'entity_type' => Patient::class,
        'entity_id' => $patient->id,
    ]);
    $patient->delete();

    $row = app(SystemActivityAdminService::class)->findPresented($log->id);

    expect($row['about'])->toBe('Rana Haddad (deleted)')
        ->and($row['description'])->toContain('Rana Haddad (deleted)')
        ->and($row['description'])->not->toMatch('/#\d+/');
});

it('uses a safe noun when a hard-deleted subject cannot be resolved', function (): void {
    $log = AuditLog::query()->create([
        'user_id' => null,
        'action' => 'reminder.sent',
        'entity_type' => AppointmentSchedule::class,
        'entity_id' => 987654,
        'new_values' => ['channel' => 'whatsapp'],
    ]);

    $row = app(SystemActivityAdminService::class)->findPresented($log->id);

    expect($row['about'])->toBe('a deleted appointment')
        ->and($row['description'])->toBe('A WhatsApp reminder was sent for a deleted appointment.')
        ->and($row['description'])->not->toContain('987654');
});

it('renders an assigned subscription as a complete business sentence', function (): void {
    $admin = User::factory()->admin()->create(['first_name' => 'Admin', 'middle_name' => null, 'last_name' => 'User']);
    $therapistUser = User::factory()->therapist()->create(['first_name' => 'Ali', 'middle_name' => null, 'last_name' => 'Hassan']);
    $therapist = TherapistProfile::factory()->create(['user_id' => $therapistUser->id]);
    $plan = SubscriptionPlan::factory()->create(['name' => 'Starter']);
    $log = AuditLog::query()->create([
        'user_id' => $admin->id,
        'action' => 'therapist.subscription_assigned',
        'entity_type' => TherapistProfile::class,
        'entity_id' => $therapist->id,
        'new_values' => ['plan_id' => $plan->id],
    ]);

    $row = app(SystemActivityAdminService::class)->findPresented($log->id);

    expect($row['description'])->toBe('Admin User assigned the Starter plan to Ali Hassan.');
});

it('keeps mixed-type resolution query count constant from 20 to 500 rows', function (): void {
    $actor = User::factory()->admin()->create();
    $patient = Patient::factory()->create();
    $therapist = TherapistProfile::factory()->create();
    $injury = Injury::factory()->create();
    $plan = SubscriptionPlan::factory()->create();
    $targets = [
        [Patient::class, $patient->id, 'patient.created'],
        [TherapistProfile::class, $therapist->id, 'therapist.profile_updated'],
        [Injury::class, $injury->id, 'injury.opened'],
        [SubscriptionPlan::class, $plan->id, 'subscription_plan.updated'],
        [User::class, $actor->id, 'device.new_login'],
    ];
    $now = now();
    $rows = [];
    for ($index = 0; $index < 500; $index++) {
        [$type, $id, $action] = $targets[$index % count($targets)];
        $rows[] = [
            'user_id' => $actor->id,
            'action' => $action,
            'entity_type' => $type,
            'entity_id' => $id,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => null,
            'user_agent' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
    AuditLog::query()->insert($rows);

    $service = app(SystemActivityAdminService::class);
    $countFor = function (int $perPage) use ($service): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->paginate($perPage, null, null, 'all', 'all', 'all', 'all', 'all', null, null);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($countFor(20))->toBe($countFor(500));
});

it('searches resolved entity fields in the database with correct totals beyond page one', function (): void {
    $patientUser = User::factory()->patient()->create(['first_name' => 'PatientNeedle', 'last_name' => 'Person']);
    $patient = Patient::factory()->create(['user_id' => $patientUser->id]);
    $therapistUser = User::factory()->therapist()->create(['first_name' => 'TherapistNeedle', 'last_name' => 'Person']);
    $therapist = TherapistProfile::factory()->create(['user_id' => $therapistUser->id]);
    $injury = Injury::factory()->create(['title' => 'InjuryNeedle recovery']);
    $plan = SubscriptionPlan::factory()->create(['name' => 'PlanNeedle']);
    $old = now()->subDay();

    foreach ([
        [Patient::class, $patient->id, 'patient.created'],
        [TherapistProfile::class, $therapist->id, 'therapist.profile_updated'],
        [Injury::class, $injury->id, 'injury.opened'],
        [SubscriptionPlan::class, $plan->id, 'subscription_plan.updated'],
    ] as [$type, $id, $action]) {
        AuditLog::query()->create([
            'action' => $action, 'entity_type' => $type, 'entity_id' => $id,
            'created_at' => $old, 'updated_at' => $old,
        ]);
    }

    $now = now();
    AuditLog::query()->insert(array_map(static fn (int $index): array => [
        'user_id' => null, 'action' => 'settings.updated', 'entity_type' => 'settings', 'entity_id' => $index + 1,
        'old_values' => null, 'new_values' => null, 'ip_address' => null, 'user_agent' => null,
        'created_at' => $now, 'updated_at' => $now,
    ], range(1, 120)));

    $service = app(SystemActivityAdminService::class);
    foreach (['PatientNeedle', 'TherapistNeedle', 'InjuryNeedle', 'PlanNeedle'] as $term) {
        $results = $service->paginate(
            perPage: 100,
            cursor: null,
            search: $term,
            panelCategory: 'all',
            action: 'all',
            actorId: 'all',
            entityType: 'all',
            datePreset: 'all',
            dateFrom: null,
            dateTo: null,
        );
        expect($results->count())->toBe(1)
            ->and($results->hasMorePages())->toBeFalse();
    }
});
