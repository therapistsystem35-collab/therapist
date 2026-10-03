<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Migration round trip and existing-row safety (T1 scope 6.1, 6.2)
|--------------------------------------------------------------------------
|
| Spec 16.9: all migrations additive and reversible, existing rows take the new
| column default and nothing else is rewritten.
|
| These tests drive the migrator directly. RefreshDatabase has already migrated
| the schema inside a transaction, and DDL in Postgres is transactional, so
| rolling back and re-migrating here is contained to this test's transaction.
|
*/

/** The eleven migrations T1 adds, newest first. */
function t1MigrationNames(): array
{
    return [
        '2026_10_03_000011_add_actor_type_to_audit_logs_table',
        '2026_10_03_000010_add_source_to_appointment_schedules_table',
        '2026_10_03_000009_create_booking_otps_table',
        '2026_10_03_000008_create_booking_blocklist_table',
        '2026_10_03_000007_create_booking_strikes_table',
        '2026_10_03_000006_create_booking_requests_table',
        '2026_10_03_000005_create_booking_blocks_table',
        '2026_10_03_000004_create_booking_working_hours_table',
        '2026_10_03_000003_create_booking_location_settings_table',
        '2026_10_03_000002_create_booking_slug_history_table',
        '2026_10_03_000001_create_booking_settings_table',
    ];
}

/**
 * Rolls back exactly the named migrations, newest first, by running each one's
 * down() and removing its row from the migrations table. Never by step count:
 * a newer unrelated migration in the same batch would otherwise be rolled back
 * instead. A following `migrate` re-applies only these, since nothing else is
 * pending.
 *
 * @param  list<string>  $names  newest first
 */
function rollbackBookingMigrations(array $names): void
{
    foreach ($names as $name) {
        $migration = require database_path("migrations/{$name}.php");
        $migration->down();

        DB::table('migrations')->where('migration', $name)->delete();
    }
}

/** The v1.2 schema delta, which sits on top of the T1 migrations. */
const BOOKING_V12_MIGRATION = '2026_10_04_000001_booking_v12_schema_delta';

/** Every booking migration, newest first, for a full rollback. */
function bookingFullRollbackNames(): array
{
    return [BOOKING_V12_MIGRATION, ...t1MigrationNames()];
}

/** The two T1 migrations that alter existing tables, newest first. */
function t1ColumnMigrationNames(): array
{
    return array_slice(t1MigrationNames(), 0, 2);
}

/** @return list<string> */
function t1BookingTables(): array
{
    return [
        'booking_settings',
        'booking_slug_history',
        'booking_location_settings',
        'booking_working_hours',
        'booking_blocks',
        'booking_requests',
        'booking_strikes',
        'booking_blocklist',
        'booking_otps',
    ];
}

it('creates every booking table and both added columns', function (): void {
    foreach (t1BookingTables() as $table) {
        expect(Schema::hasTable($table))->toBeTrue("{$table} should exist");
    }

    expect(Schema::hasColumn('appointment_schedules', 'source'))->toBeTrue()
        ->and(Schema::hasColumn('audit_logs', 'actor_type'))->toBeTrue();
});

it('has already dropped status_source, the precondition for adding source', function (): void {
    // Spec 16 preamble: appointment_schedules must never carry both.
    expect(Schema::hasColumn('appointment_schedules', 'status_source'))->toBeFalse();
});

it('rolls the booking migrations back and forward again without error', function (): void {
    rollbackBookingMigrations(bookingFullRollbackNames());

    foreach (t1BookingTables() as $table) {
        expect(Schema::hasTable($table))->toBeFalse("{$table} should be gone after rollback");
    }

    expect(Schema::hasColumn('appointment_schedules', 'source'))->toBeFalse()
        ->and(Schema::hasColumn('audit_logs', 'actor_type'))->toBeFalse();

    Artisan::call('migrate');

    foreach (t1BookingTables() as $table) {
        expect(Schema::hasTable($table))->toBeTrue("{$table} should be back after re-migrate");
    }

    expect(Schema::hasColumn('appointment_schedules', 'source'))->toBeTrue()
        ->and(Schema::hasColumn('audit_logs', 'actor_type'))->toBeTrue();
});

it('leaves every existing appointment column untouched except the new source default', function (): void {
    // Build a row, drop `source`, then re-add it the way the migration does, and
    // compare the FULL column set before and after — not a sample.
    $appointment = AppointmentSchedule::factory()->create([
        'guest_patient_name' => null,
        'notes' => 'pre-existing note',
    ]);

    $id = (int) $appointment->id;

    $columnsBeforeDrop = array_keys((array) DB::table('appointment_schedules')->where('id', $id)->first());

    // Simulate the pre-migration world.
    rollbackBookingMigrations(t1ColumnMigrationNames()); // actor_type + source
    expect(Schema::hasColumn('appointment_schedules', 'source'))->toBeFalse();

    $before = (array) DB::table('appointment_schedules')->where('id', $id)->first();
    expect($before)->not->toBeEmpty('the row must survive dropping the column');

    // Re-apply.
    Artisan::call('migrate');
    expect(Schema::hasColumn('appointment_schedules', 'source'))->toBeTrue();

    $after = (array) DB::table('appointment_schedules')->where('id', $id)->first();

    // Every column that existed before the migration is byte-identical after it.
    foreach ($before as $column => $value) {
        expect($after[$column])->toBe($value, "{$column} must not be rewritten by the migration");
    }

    // The only difference is the new column, defaulted.
    expect(array_values(array_diff(array_keys($after), array_keys($before))))->toBe(['source'])
        ->and($after['source'])->toBe('manual')
        ->and(array_keys($after))->toBe($columnsBeforeDrop);
});

it('defaults pre-existing audit rows to a null actor_type', function (): void {
    $log = app(\App\Core\Audit\Services\AuditLogService::class)->log('test.action');

    expect(DB::table('audit_logs')->where('id', $log->id)->value('actor_type'))->toBeNull();
});

it('counts no appointment rows lost across a rollback and re-migrate', function (): void {
    AppointmentSchedule::factory()->count(3)->create();

    $countBefore = DB::table('appointment_schedules')->count();
    $checksumBefore = DB::table('appointment_schedules')
        ->orderBy('id')
        ->get(['id', 'date', 'time', 'status', 'patient_id', 'therapist_location_id', 'timezone'])
        ->toJson();

    rollbackBookingMigrations(t1ColumnMigrationNames());
    Artisan::call('migrate');

    expect(DB::table('appointment_schedules')->count())->toBe($countBefore)
        ->and(
            DB::table('appointment_schedules')
                ->orderBy('id')
                ->get(['id', 'date', 'time', 'status', 'patient_id', 'therapist_location_id', 'timezone'])
                ->toJson()
        )->toBe($checksumBefore);
});

it('applies the v1.2 schema delta: new columns in, old public form columns out', function (): void {
    expect(Schema::hasColumn('booking_settings', 'notify_email'))->toBeTrue()
        ->and(Schema::hasColumn('booking_settings', 'approval_mode'))->toBeFalse()
        ->and(Schema::hasColumn('booking_requests', 'confirmed_directly'))->toBeTrue();

    foreach (['dob', 'gender', 'email', 'heard_from'] as $column) {
        expect(Schema::hasColumn('booking_requests', $column))->toBeFalse("{$column} should be gone");
    }

    $expiry = collect(Schema::getColumns('booking_requests'))->firstWhere('name', 'expires_at');
    expect($expiry['nullable'])->toBeTrue();
});

it('defaults notify_email to on and confirmed_directly to off', function (): void {
    $settings = BookingSettings::factory()->create();
    $request = BookingRequest::factory()->create();

    expect(DB::table('booking_settings')->where('id', $settings->id)->value('notify_email'))->toBeTrue()
        ->and(DB::table('booking_requests')->where('id', $request->id)->value('confirmed_directly'))->toBeFalse();
});

it('rolls the v1.2 delta back and forward with a direct confirm row in place', function (): void {
    $direct = BookingRequest::factory()->confirmedDirectly()->create();
    expect($direct->expires_at)->toBeNull();

    rollbackBookingMigrations([BOOKING_V12_MIGRATION]);

    // down() back-fills the expiry so NOT NULL can return, and the row survives.
    expect(Schema::hasColumn('booking_settings', 'approval_mode'))->toBeTrue()
        ->and(Schema::hasColumn('booking_requests', 'confirmed_directly'))->toBeFalse()
        ->and(DB::table('booking_requests')->where('id', $direct->id)->value('expires_at'))->not->toBeNull();

    Artisan::call('migrate');

    expect(Schema::hasColumn('booking_requests', 'confirmed_directly'))->toBeTrue()
        ->and(DB::table('booking_requests')->where('id', $direct->id)->exists())->toBeTrue();
});
