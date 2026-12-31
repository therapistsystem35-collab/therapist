<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL does not index foreign keys on its own. These columns are either filtered by queries (a therapist's own
 * exercises, template usage, a patient's form count) or sit under an ON DELETE cascade / set null, where deleting
 * the parent (a case, session, exercise, location or patient) scanned the whole child table. Audit-only columns
 * (created_by, uploaded_by and the like) are left out: nothing filters on them and their parents are never deleted.
 *
 * `therapist_exercise_pins_lookup_index` repeats the columns of `therapist_exercise_pins_unique` exactly, so it is
 * dropped: it cost a write per pin and served no query the unique index does not.
 */
return new class extends Migration
{
    /** @var array<string, list<string|list<string>>> */
    private const array INDEXES = [
        'appointment_schedules' => ['injury_id', 'workout_session_id', 'therapist_location_id'],
        'session_exercise' => ['exercise_id'],
        'therapist_exercise_pins' => ['exercise_id'],
        'therapist_exercise_visibility' => ['exercise_id'],
        'exercise' => ['user_id'],
        // (template_id, therapist_id) serves the template usage lookup and the templates foreign key at once.
        'form_entries' => [['template_id', 'therapist_id'], 'patient_user_id'],
        'transactions' => ['patient_id'],
        'appointment_reminder_messages' => ['patient_id'],
        'booking_requests' => ['patient_id'],
        'guardian_patients' => ['patient_id'],
        'case_agent_briefs' => ['patient_id'],
        'case_agent_brief_requests' => ['patient_id', 'injury_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column) {
                    $table->index($column);
                }
            });
        }

        Schema::table('therapist_exercise_pins', function (Blueprint $table): void {
            $table->dropIndex('therapist_exercise_pins_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_exercise_pins', function (Blueprint $table): void {
            $table->index(['therapist_user_id', 'exercise_id'], 'therapist_exercise_pins_lookup_index');
        });

        foreach (self::INDEXES as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column) {
                    $table->dropIndex(is_array($column) ? $column : [$column]);
                }
            });
        }
    }
};
