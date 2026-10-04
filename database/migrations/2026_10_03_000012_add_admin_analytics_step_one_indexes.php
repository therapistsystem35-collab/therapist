<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX IF NOT EXISTS payments_paid_at_currency_subscription_index ON payments (paid_at, currency, subscription_id) WHERE status = 'paid'");
        DB::statement('CREATE INDEX IF NOT EXISTS audit_logs_action_created_at_index ON audit_logs (action, created_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS therapist_profiles_created_at_user_id_index ON therapist_profiles (created_at, user_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS patients_created_at_therapist_id_active_index ON patients (created_at, therapist_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS payments_paid_at_currency_subscription_index');
        DB::statement('DROP INDEX IF EXISTS audit_logs_action_created_at_index');
        DB::statement('DROP INDEX IF EXISTS therapist_profiles_created_at_user_id_index');
        DB::statement('DROP INDEX IF EXISTS patients_created_at_therapist_id_active_index');
    }
};
