<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE INDEX IF NOT EXISTS injuries_therapist_id_injury_date_end_date_index ON injuries (therapist_id, injury_date, end_date)',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS injuries_therapist_id_injury_date_end_date_index');
    }
};
