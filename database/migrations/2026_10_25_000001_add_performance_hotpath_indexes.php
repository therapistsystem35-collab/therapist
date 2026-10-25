<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * P7-04 / P7-05 / P7-06 — indexes for subscription expiry scans, audit inbox
 * sort, and notification inbox sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE INDEX IF NOT EXISTS therapist_profiles_subscription_ends_at_not_null_index
             ON therapist_profiles (subscription_ends_at)
             WHERE subscription_ends_at IS NOT NULL',
        );

        DB::statement(
            'CREATE INDEX IF NOT EXISTS audit_logs_created_at_id_desc_index
             ON audit_logs (created_at DESC, id DESC)',
        );

        DB::statement(
            'CREATE INDEX IF NOT EXISTS notifications_to_user_id_created_at_index
             ON notifications (to_user_id, created_at DESC)',
        );

        DB::statement(
            'CREATE INDEX IF NOT EXISTS notifications_user_id_created_at_index
             ON notifications (user_id, created_at DESC)',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS therapist_profiles_subscription_ends_at_not_null_index');
        DB::statement('DROP INDEX IF EXISTS audit_logs_created_at_id_desc_index');
        DB::statement('DROP INDEX IF EXISTS notifications_to_user_id_created_at_index');
        DB::statement('DROP INDEX IF EXISTS notifications_user_id_created_at_index');
    }
};
