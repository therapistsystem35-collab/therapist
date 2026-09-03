<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

function createWhatsAppAuditTherapist(): array
{
    $therapistUser = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    return compact('therapistUser', 'profile');
}

function createWhatsAppAuditPatient(User $therapistUser): Patient
{
    $patientUser = User::factory()->patient()->create();

    return Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
    ]);
}

function createWhatsAppActivationAudit(Patient $patient, Carbon $createdAt, ?int $actorUserId = null): AuditLog
{
    $log = AuditLog::query()->create([
        'user_id' => $actorUserId,
        'action' => 'patient.portal_activation_sent',
        'entity_type' => Patient::class,
        'entity_id' => $patient->id,
        'new_values' => ['patient_id' => $patient->id],
    ]);
    $log->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

    return $log->fresh();
}

function createWhatsAppResendAudit(Patient $patient, Carbon $createdAt, ?int $actorUserId = null): AuditLog
{
    $log = AuditLog::query()->create([
        'user_id' => $actorUserId,
        'action' => 'patient.portal_activation_resent',
        'entity_type' => Patient::class,
        'entity_id' => $patient->id,
        'new_values' => ['patient_id' => $patient->id],
    ]);
    $log->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

    return $log->fresh();
}

function createWhatsAppReminderAudit(User $therapistUser, Patient $patient, Carbon $createdAt): AuditLog
{
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapistUser->id,
        'patient_id' => $patient->id,
    ]);

    $log = AuditLog::query()->create([
        'user_id' => null,
        'action' => 'reminder.sent',
        'entity_type' => AppointmentSchedule::class,
        'entity_id' => $appointment->id,
        'new_values' => ['appointment_id' => $appointment->id, 'channel' => 'whatsapp'],
    ]);
    $log->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

    return $log->fresh();
}

describe('AuditLogRepository::whatsAppUsageCounts', function (): void {
    it('scopes activation and reminder counts to the requested therapist only', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));
        $from = Carbon::parse('2026-06-01')->startOfDay();
        $to = Carbon::parse('2026-06-30')->endOfDay();

        ['therapistUser' => $therapistA] = createWhatsAppAuditTherapist();
        ['therapistUser' => $therapistB] = createWhatsAppAuditTherapist();

        $patientA = createWhatsAppAuditPatient($therapistA);
        $patientB = createWhatsAppAuditPatient($therapistB);

        createWhatsAppActivationAudit($patientA, Carbon::parse('2026-06-10 10:00:00'));
        createWhatsAppActivationAudit($patientB, Carbon::parse('2026-06-10 11:00:00'));
        createWhatsAppReminderAudit($therapistA, $patientA, Carbon::parse('2026-06-11 09:00:00'));
        createWhatsAppReminderAudit($therapistB, $patientB, Carbon::parse('2026-06-11 10:00:00'));

        $repository = app(IAuditLogRepository::class);
        $countsA = $repository->whatsAppUsageCounts((int) $therapistA->id, $from, $to);
        $countsB = $repository->whatsAppUsageCounts((int) $therapistB->id, $from, $to);

        expect($countsA)->toBe(['activation' => 1, 'reminders' => 1])
            ->and($countsB)->toBe(['activation' => 1, 'reminders' => 1]);

        Carbon::setTestNow();
    });

    it('does not count patient.portal_activation_resent toward activation totals', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));
        $from = Carbon::parse('2026-06-01')->startOfDay();
        $to = Carbon::parse('2026-06-30')->endOfDay();

        ['therapistUser' => $therapistUser] = createWhatsAppAuditTherapist();
        $patient = createWhatsAppAuditPatient($therapistUser);

        createWhatsAppActivationAudit($patient, Carbon::parse('2026-06-10 10:00:00'));
        createWhatsAppResendAudit($patient, Carbon::parse('2026-06-10 10:01:00'));

        $counts = app(IAuditLogRepository::class)->whatsAppUsageCounts((int) $therapistUser->id, $from, $to);

        expect($counts['activation'])->toBe(1)
            ->and($counts['reminders'])->toBe(0);

        Carbon::setTestNow();
    });

    it('includes rows exactly on from and to boundaries and excludes rows outside', function (): void {
        ['therapistUser' => $therapistUser] = createWhatsAppAuditTherapist();
        $patient = createWhatsAppAuditPatient($therapistUser);

        $from = Carbon::parse('2026-06-10 00:00:00');
        $to = Carbon::parse('2026-06-10 23:59:59');

        createWhatsAppActivationAudit($patient, Carbon::parse('2026-06-09 23:59:59'));
        createWhatsAppActivationAudit($patient, Carbon::parse('2026-06-10 00:00:00'));
        createWhatsAppActivationAudit($patient, Carbon::parse('2026-06-10 23:59:59'));
        createWhatsAppActivationAudit($patient, Carbon::parse('2026-06-11 00:00:00'));

        $counts = app(IAuditLogRepository::class)->whatsAppUsageCounts((int) $therapistUser->id, $from, $to);

        expect($counts['activation'])->toBe(2)
            ->and($counts['reminders'])->toBe(0);
    });

    it('returns zeros for a therapist with no matching audit rows', function (): void {
        ['therapistUser' => $therapistUser] = createWhatsAppAuditTherapist();

        $counts = app(IAuditLogRepository::class)->whatsAppUsageCounts(
            (int) $therapistUser->id,
            Carbon::parse('2026-01-01')->startOfDay(),
            Carbon::parse('2026-12-31')->endOfDay(),
        );

        expect($counts)->toBe(['activation' => 0, 'reminders' => 0]);
    });
});
