<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Additive indexes for Admin Analytics v2 (phase 2A). Nothing is dropped or altered.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS subscriptions_therapist_id_created_at_id_index ON subscriptions (therapist_id, created_at DESC, id DESC)');
        DB::statement('CREATE INDEX IF NOT EXISTS appointment_schedules_therapist_id_created_at_index ON appointment_schedules (therapist_id, created_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS patients_therapist_id_created_at_active_index ON patients (therapist_id, created_at) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX IF NOT EXISTS injuries_therapist_id_created_at_index ON injuries (therapist_id, created_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS case_agent_brief_requests_created_at_index ON case_agent_brief_requests (created_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS subscriptions_therapist_id_created_at_id_index');
        DB::statement('DROP INDEX IF EXISTS appointment_schedules_therapist_id_created_at_index');
        DB::statement('DROP INDEX IF EXISTS patients_therapist_id_created_at_active_index');
        DB::statement('DROP INDEX IF EXISTS injuries_therapist_id_created_at_index');
        DB::statement('DROP INDEX IF EXISTS case_agent_brief_requests_created_at_index');
    }
};
