<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE INDEX IF NOT EXISTS audit_logs_created_at_index ON audit_logs (created_at)',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS audit_logs_created_at_index');
    }
};
