<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('patients', 'date_of_birth') || ! Schema::hasColumn('patients', 'gender')) {
            return;
        }

        if (! Schema::hasColumn('users', 'date_of_birth') || ! Schema::hasColumn('users', 'gender')) {
            return;
        }

        DB::statement(<<<'SQL'
            UPDATE users
            SET date_of_birth = p.date_of_birth,
                gender        = p.gender
            FROM patients p
            WHERE users.id = p.user_id
              AND p.date_of_birth IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'date_of_birth') || ! Schema::hasColumn('users', 'gender')) {
            return;
        }

        DB::statement(<<<'SQL'
            UPDATE users
            SET date_of_birth = NULL,
                gender        = NULL
        SQL);
    }
};
