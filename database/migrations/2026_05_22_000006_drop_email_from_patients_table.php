<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('patients', 'email')) {
            return;
        }

        DB::statement(<<<'SQL'
            UPDATE users
            SET email = p.email
            FROM patients p
            WHERE users.id = p.user_id
              AND p.email IS NOT NULL
              AND (users.email IS NULL OR users.email = '')
        SQL);

        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn('email');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('patients', 'email')) {
            return;
        }

        Schema::table('patients', function (Blueprint $table): void {
            $table->string('email')->nullable();
        });
    }
};
