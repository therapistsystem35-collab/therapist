<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS users_role_idx ON users (role)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_role_idx');
    }
};
