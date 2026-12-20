<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Booking schema smoke test
|--------------------------------------------------------------------------
|
| Every table and column the Booking code reads must exist after the migrations run, so an unrun or missing
| migration fails here instead of as a 500 on a page.
|
*/

dataset('booking_schema', [
    'booking_requests' => ['booking_requests', ['id', 'uuid', 'therapist_id', 'therapist_location_id', 'patient_id', 'phone_owner_user_id', 'source', 'patient_type', 'confirmed_directly', 'phone_verified', 'date', 'start_time', 'duration_min', 'timezone_snapshot', 'status', 'phone_e164', 'phone_hash', 'holder_phone_hash', 'holder_changed_at', 'locale', 'full_name', 'utm', 'src', 'reject_reason', 'manage_token_hash', 'idempotency_key', 'expires_at', 'decided_by', 'decided_at', 'appointment_schedule_id', 'purged_at', 'ip_hash', 'nudged_at', 'created_at', 'updated_at']],
    'booking_settings' => ['booking_settings', ['therapist_id', 'enabled', 'slug', 'new_duration_min', 'returning_duration_min', 'buffer_min', 'slot_step_min', 'min_notice_hours', 'horizon_days', 'daily_cap', 'response_window_hours', 'cancel_cutoff_hours', 'strike_limit', 'max_upcoming_per_phone', 'notify_email']],
    'booking_blocks' => ['booking_blocks', ['therapist_id', 'therapist_location_id', 'start_date', 'end_date', 'start_time', 'end_time', 'label']],
    'booking_blocked_phones' => ['booking_blocked_phones', ['id', 'therapist_id', 'phone_hash', 'phone_hint', 'created_at']],
    'booking_location_settings' => ['booking_location_settings', ['therapist_id', 'therapist_location_id', 'offered', 'capacity']],
    'booking_otps' => ['booking_otps', ['therapist_id', 'phone_hash', 'code_hash', 'attempts', 'expires_at', 'verified_at', 'invalidated_at', 'created_at']],
    'booking_slug_history' => ['booking_slug_history', ['therapist_id', 'slug', 'mode', 'created_at']],
    'booking_strikes' => ['booking_strikes', ['therapist_id', 'phone_hash', 'appointment_schedule_id', 'created_at']],
    'booking_working_hours' => ['booking_working_hours', ['therapist_id', 'therapist_location_id', 'weekday', 'start_time', 'end_time']],
    'booking_link_visits' => ['booking_link_visits', ['therapist_id', 'date', 'src', 'visits']],
    'appointment_schedules' => ['appointment_schedules', ['source', 'location_type', 'therapist_location_id', 'status', 'date', 'time', 'duration']],
    'appointment_status_events' => ['appointment_status_events', ['appointment_schedule_id', 'to_status', 'occurred_at', 'source']],
    'users' => ['users', ['locale', 'phone', 'phone_normalized']],
    'audit_logs' => ['audit_logs', ['actor_type', 'action', 'entity_type', 'entity_id']],
]);

it('has the table and the columns the Booking code reads', function (string $table, array $columns): void {
    expect(Schema::hasTable($table))->toBeTrue("Table {$table} is missing, run the migrations.");
    expect(Schema::hasColumns($table, $columns))->toBeTrue("Table {$table} lacks one of: ".implode(', ', $columns));
})->with('booking_schema');

it('keeps a unique index on booking_link_visits (therapist_id, date, src) for the upsert', function (): void {
    $unique = collect(Schema::getIndexes('booking_link_visits'))
        ->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['therapist_id', 'date', 'src']);

    expect($unique)->toBeTrue('The INSERT ... ON CONFLICT (therapist_id, date, src) needs this unique index.');
});
