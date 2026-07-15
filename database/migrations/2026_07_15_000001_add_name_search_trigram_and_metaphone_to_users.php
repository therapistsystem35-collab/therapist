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
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::table('users', function (Blueprint $table): void {
            $table->string('name_metaphone')->nullable()->after('last_name');
            $table->index('name_metaphone', 'users_name_metaphone_index');
        });

        DB::statement('CREATE INDEX IF NOT EXISTS users_first_name_trgm_idx ON users USING GIN (first_name gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS users_last_name_trgm_idx ON users USING GIN (last_name gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_first_name_trgm_idx');
        DB::statement('DROP INDEX IF EXISTS users_last_name_trgm_idx');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_name_metaphone_index');
            $table->dropColumn('name_metaphone');
        });
    }
};
