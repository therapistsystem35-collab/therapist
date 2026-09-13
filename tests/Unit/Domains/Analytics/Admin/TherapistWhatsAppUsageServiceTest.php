<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Analytics\Admin\Services\TherapistWhatsAppUsageService;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

function createWhatsAppUsageAuditLog(array $attributes, Carbon $createdAt): AuditLog
{
    $log = AuditLog::query()->create($attributes);
    $log->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

    return $log->fresh();
}

describe('TherapistWhatsAppUsageService', function (): void {
    it('resolves daily preset to today and aggregates counts', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-04 14:00:00'));

        $therapistUser = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        $patientUser = User::factory()->patient()->create();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistUser->id,
        ]);

        createWhatsAppUsageAuditLog([
            'action' => 'patient.portal_activation_sent',
            'entity_type' => Patient::class,
            'entity_id' => $patient->id,
        ], Carbon::parse('2026-06-04 09:00:00'));

        createWhatsAppUsageAuditLog([
            'action' => 'patient.portal_activation_sent',
            'entity_type' => Patient::class,
            'entity_id' => $patient->id,
        ], Carbon::parse('2026-06-03 09:00:00'));

        $usage = app(TherapistWhatsAppUsageService::class)->getUsage(
            (int) $therapistUser->id,
            'daily',
            null,
            null,
        );

        expect($usage->activation)->toBe(1)
            ->and($usage->reminders)->toBe(0)
            ->and($usage->total)->toBe(1)
            ->and($usage->periodLabel)->toBe('Today');

        Carbon::setTestNow();
    });

    it('uses custom range when both dates are supplied', function (): void {
        $therapistUser = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        $patientUser = User::factory()->patient()->create();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistUser->id,
        ]);

        createWhatsAppUsageAuditLog([
            'action' => 'patient.portal_activation_sent',
            'entity_type' => Patient::class,
            'entity_id' => $patient->id,
        ], Carbon::parse('2026-03-15 12:00:00'));

        createWhatsAppUsageAuditLog([
            'action' => 'patient.portal_activation_sent',
            'entity_type' => Patient::class,
            'entity_id' => $patient->id,
        ], Carbon::parse('2026-04-01 12:00:00'));

        $usage = app(TherapistWhatsAppUsageService::class)->getUsage(
            (int) $therapistUser->id,
            'monthly',
            '2026-03-01',
            '2026-03-31',
        );

        expect($usage->activation)->toBe(1)
            ->and($usage->total)->toBe(1)
            ->and($usage->periodLabel)->toBe('2026-03-01 to 2026-03-31');
    });

    it('falls back to the period preset when only one custom date is supplied', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00'));

        $therapistUser = User::factory()->therapist()->create();
        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);
        $patientUser = User::factory()->patient()->create();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $therapistUser->id,
        ]);

        // Inside June preset window
        createWhatsAppUsageAuditLog([
            'action' => 'patient.portal_activation_sent',
            'entity_type' => Patient::class,
            'entity_id' => $patient->id,
        ], Carbon::parse('2026-06-10 12:00:00'));

        // Outside June preset window (only one custom date supplied → ignore custom, use monthly)
        createWhatsAppUsageAuditLog([
            'action' => 'patient.portal_activation_sent',
            'entity_type' => Patient::class,
            'entity_id' => $patient->id,
        ], Carbon::parse('2026-03-15 12:00:00'));

        $usage = app(TherapistWhatsAppUsageService::class)->getUsage(
            (int) $therapistUser->id,
            'monthly',
            '2026-03-01',
            null,
        );

        expect($usage->activation)->toBe(1)
            ->and($usage->total)->toBe(1)
            ->and($usage->periodLabel)->toBe('This month');

        Carbon::setTestNow();
    });
});
