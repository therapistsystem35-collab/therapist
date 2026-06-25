<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quota_limits')) {
            return;
        }

        if (Schema::hasColumn('quota_limits', 'nunmber') && ! Schema::hasColumn('quota_limits', 'number')) {
            DB::statement('ALTER TABLE quota_limits RENAME COLUMN nunmber TO number');
        }

        if (Schema::hasColumn('quota_limits', 'nb_patients')) {
            DB::statement('ALTER TABLE quota_limits DROP COLUMN IF EXISTS nb_patients');
        }

        if (Schema::hasColumn('quota_limits', 'nb_storage')) {
            DB::statement('ALTER TABLE quota_limits DROP COLUMN IF EXISTS nb_storage');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('quota_limits')) {
            return;
        }

        if (Schema::hasColumn('quota_limits', 'number') && ! Schema::hasColumn('quota_limits', 'nunmber')) {
            DB::statement('ALTER TABLE quota_limits RENAME COLUMN number TO nunmber');
        }
    }
};
