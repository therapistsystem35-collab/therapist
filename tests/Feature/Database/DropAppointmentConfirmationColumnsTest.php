<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The cleanup migration drops appointment_schedules.status_source and
 * therapist_profiles.analytics_confirmation_note_dismissed_at. It must be
 * structure-only: every appointment row survives the drop byte for byte.
 *
 * The suite database is already fully migrated, so each test rewinds with the
 * migration's own down() to rebuild the pre-cleanup schema, seeds rows, then
 * runs up() and compares.
 */
function confirmationCleanupMigration(): object
{
    return require database_path('migrations/2026_09_29_000001_drop_appointment_confirmation_columns.php');
}

/**
 * The columns the drop must not disturb, in a stable order.
 *
 * @return list<string>
 */
function confirmationCleanupPreservedColumns(): array
{
    return [
        'id', 'therapist_id', 'patient_id', 'date', 'time', 'duration',
        'status', 'reminder_job_id', 'reminder_sent_at', 'close_job_id',
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function confirmationCleanupSnapshot(): array
{
    return DB::table('appointment_schedules')
        ->select(confirmationCleanupPreservedColumns())
        ->orderBy('id')
        ->get()
        ->map(static fn (object $row): array => (array) $row)
        ->all();
}

beforeEach(function (): void {
    // Rewind to the pre-cleanup schema so up() has something to drop.
    confirmationCleanupMigration()->down();

    expect(Schema::hasColumn('appointment_schedules', 'status_source'))->toBeTrue()
        ->and(Schema::hasColumn('therapist_profiles', 'analytics_confirmation_note_dismissed_at'))->toBeTrue();
});

it('preserves every appointment row and field when dropping the columns', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    $statuses = ['scheduled', 'completed', 'cancelled', 'missed'];

    foreach ($statuses as $i => $status) {
        DB::table('appointment_schedules')->insert([
            'therapist_id' => $therapist->id,
            'patient_id' => $patient->id,
            'date' => '2026-06-0'.($i + 1),
            'time' => sprintf('%02d:00:00', 9 + $i),
            'duration' => 30 + $i,
            'type' => 'followup',
            'status' => $status,
            'status_source' => $i % 2 === 0 ? 'therapist' : 'system',
            'reminder_job_id' => 'reminder-job-'.$i,
            'reminder_sent_at' => now()->subDays($i + 1),
            'close_job_id' => 'close-job-'.$i,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $before = confirmationCleanupSnapshot();
    $countBefore = DB::table('appointment_schedules')->count();

    expect($before)->toHaveCount(count($statuses));

    confirmationCleanupMigration()->up();

    expect(Schema::hasColumn('appointment_schedules', 'status_source'))->toBeFalse()
        ->and(Schema::hasColumn('therapist_profiles', 'analytics_confirmation_note_dismissed_at'))->toBeFalse();

    $after = confirmationCleanupSnapshot();

    expect(DB::table('appointment_schedules')->count())->toBe($countBefore)
        ->and($after)->toHaveCount(count($statuses))
        ->and($after)->toEqual($before);

    // Every status is still present and unchanged.
    expect(array_column($after, 'status'))->toEqualCanonicalizing($statuses);
});

it('leaves therapist profile rows intact when dropping the dismissal column', function (): void {
    $therapist = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    DB::table('therapist_profiles')
        ->where('id', $profile->id)
        ->update(['analytics_confirmation_note_dismissed_at' => now()]);

    $countBefore = DB::table('therapist_profiles')->count();

    confirmationCleanupMigration()->up();

    expect(DB::table('therapist_profiles')->count())->toBe($countBefore)
        ->and(DB::table('therapist_profiles')->where('id', $profile->id)->exists())->toBeTrue()
        ->and((int) DB::table('therapist_profiles')->where('id', $profile->id)->value('user_id'))
        ->toBe((int) $therapist->id);
});

it('is reversible and idempotent in both directions', function (): void {
    $migration = confirmationCleanupMigration();

    $migration->up();
    expect(Schema::hasColumn('appointment_schedules', 'status_source'))->toBeFalse();

    // Guarded: a second up() on an already-dropped schema is a no-op.
    $migration->up();
    expect(Schema::hasColumn('appointment_schedules', 'status_source'))->toBeFalse();

    $migration->down();
    expect(Schema::hasColumn('appointment_schedules', 'status_source'))->toBeTrue()
        ->and(Schema::hasColumn('therapist_profiles', 'analytics_confirmation_note_dismissed_at'))->toBeTrue();

    $migration->up();
    expect(Schema::hasColumn('appointment_schedules', 'status_source'))->toBeFalse()
        ->and(Schema::hasColumn('therapist_profiles', 'analytics_confirmation_note_dismissed_at'))->toBeFalse();
});
