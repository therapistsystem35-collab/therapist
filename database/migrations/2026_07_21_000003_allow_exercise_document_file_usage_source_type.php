<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE file_usage
            ADD CONSTRAINT file_usage_source_type_check
            CHECK (source_type IN ('patient_document', 'injury_document', 'session_document', 'exercise_document'))
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE file_usage DROP CONSTRAINT IF EXISTS file_usage_source_type_check');
    }
};
