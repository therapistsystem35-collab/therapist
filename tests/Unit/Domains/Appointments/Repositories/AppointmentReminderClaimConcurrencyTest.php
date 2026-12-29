<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Users\Enums\UserRole;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Independent pgsql sessions for claim-for-send concurrency proofs.
 */
function registerReminderClaimProbeConnection(string $name): void
{
    config([
        "database.connections.{$name}" => config('database.connections.pgsql'),
    ]);

    DB::purge($name);
}

/**
 * Mirrors AppointmentReminderRepository::claimForSend (kept in sync for multi-connection proofs).
 */
function reminderClaimForSendOnConnection(
    ConnectionInterface $connection,
    int $appointmentId,
    string $jobId,
    string $claimToken,
): int {
    return $connection->table('appointment_schedules')
        ->where('id', $appointmentId)
        ->where('status', AppointmentStatus::Scheduled->value)
        ->whereNotNull('patient_id')
        ->where('reminder_job_id', $jobId)
        ->whereNull('reminder_sent_at')
        ->update(['reminder_job_id' => $claimToken]);
}

it('allows only one of two concurrent claim attempts for the same armed reminder token', function (): void {
    registerReminderClaimProbeConnection('pgsql_reminder_claim_setup');
    registerReminderClaimProbeConnection('pgsql_reminder_claim_a');
    registerReminderClaimProbeConnection('pgsql_reminder_claim_b');

    $setup = DB::connection('pgsql_reminder_claim_setup');
    $connA = DB::connection('pgsql_reminder_claim_a');
    $connB = DB::connection('pgsql_reminder_claim_b');

    $now = now()->toDateTimeString();
    $suffix = Str::lower(Str::random(6));
    $jobId = (string) Str::uuid();
    $claimTokenA = (string) Str::uuid();
    $claimTokenB = (string) Str::uuid();

    $therapistUserId = (int) $setup->table('users')->insertGetId([
        'first_name' => 'Claim',
        'last_name' => 'Therapist',
        'email' => "claim-th-{$suffix}@theralink.test",
        'password' => bcrypt('secret'),
        'role' => UserRole::Therapist->value,
        'is_active' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $setup->table('therapist_profiles')->insert([
        'user_id' => $therapistUserId,
        'type' => 'Physical Therapist',
        'license_nb' => 'LIC-CLAIM',
        'clinic_address' => null,
        'storage_used_bytes' => 0,
        'max_storage' => 5120,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $patientUserId = (int) $setup->table('users')->insertGetId([
        'first_name' => 'Claim',
        'last_name' => 'Patient',
        'email' => "claim-pt-{$suffix}@theralink.test",
        'phone' => '+96186'.random_int(100000, 999999),
        'password' => bcrypt('secret'),
        'role' => UserRole::Patient->value,
        'is_active' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $patientId = (int) $setup->table('patients')->insertGetId([
        'user_id' => $patientUserId,
        'therapist_id' => $therapistUserId,
        'file_no' => 'P-CLAIM-1',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $appointmentId = (int) $setup->table('appointment_schedules')->insertGetId([
        'therapist_id' => $therapistUserId,
        'patient_id' => $patientId,
        'guest_patient_name' => null,
        'injury_id' => null,
        'date' => '2026-08-01',
        'time' => '14:30:00',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'location_type' => AppointmentLocationType::Clinic->value,
        'status' => AppointmentStatus::Scheduled->value,
        'notes' => null,
        'workout_session_id' => null,
        'reminder_job_id' => $jobId,
        'reminder_sent_at' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    try {
        $connA->beginTransaction();
        $winnerRows = reminderClaimForSendOnConnection(
            $connA,
            $appointmentId,
            $jobId,
            $claimTokenA,
        );
        expect($winnerRows)->toBe(1);

        $connB->statement("SET lock_timeout = '500ms'");
        $connB->beginTransaction();

        $blockedOnRowLock = false;
        try {
            reminderClaimForSendOnConnection($connB, $appointmentId, $jobId, $claimTokenB);
        } catch (Throwable $e) {
            $blockedOnRowLock = str_contains(strtolower($e->getMessage()), 'lock');
            $connB->rollBack();
            $connB->beginTransaction();
        }

        expect($blockedOnRowLock)->toBeTrue();

        $connA->commit();

        $loserRows = reminderClaimForSendOnConnection(
            $connB,
            $appointmentId,
            $jobId,
            $claimTokenB,
        );
        expect($loserRows)->toBe(0);
        $connB->commit();

        $freshToken = (string) $setup->table('appointment_schedules')
            ->where('id', $appointmentId)
            ->value('reminder_job_id');

        expect($freshToken)->toBe($claimTokenA)
            ->and($freshToken)->not->toBe($claimTokenB);

        expect(app(AppointmentReminderRepository::class)->claimForSend(
            $appointmentId,
            $jobId,
            (string) Str::uuid(),
        ))->toBeFalse();
    } finally {
        if ($connA->transactionLevel() > 0) {
            $connA->rollBack();
        }
        if ($connB->transactionLevel() > 0) {
            $connB->rollBack();
        }

        $setup->table('appointment_schedules')->where('id', $appointmentId)->delete();
        $setup->table('patients')->where('id', $patientId)->delete();
        $setup->table('therapist_profiles')->where('user_id', $therapistUserId)->delete();
        $setup->table('users')->whereIn('id', [$therapistUserId, $patientUserId])->delete();

        DB::purge('pgsql_reminder_claim_setup');
        DB::purge('pgsql_reminder_claim_a');
        DB::purge('pgsql_reminder_claim_b');
    }
});
