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
        Schema::table('patients', function (Blueprint $table): void {
            $table->boolean('is_pinned')->default(false)->after('panel_theme');
            $table->unsignedSmallInteger('pinned_position')->nullable()->after('is_pinned');
        });

        DB::statement(
            'CREATE UNIQUE INDEX patients_therapist_pinned_position_unique
             ON patients (therapist_id, pinned_position)
             WHERE is_pinned = true AND deleted_at IS NULL AND pinned_position IS NOT NULL'
        );

        DB::statement(
            'CREATE INDEX patients_therapist_pin_sort_index
             ON patients (therapist_id, is_pinned, pinned_position, id)'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS patients_therapist_pin_sort_index');
        DB::statement('DROP INDEX IF EXISTS patients_therapist_pinned_position_unique');

        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn(['is_pinned', 'pinned_position']);
        });
    }
};
