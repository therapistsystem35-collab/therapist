<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\SystemActivityAdminService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Injuries\Models\Injury;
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
        $service->paginate(1, $perPage, null, 'all', 'all', 'all', 'all', 'all', null, null);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($countFor(20))->toBe($countFor(500));
});
