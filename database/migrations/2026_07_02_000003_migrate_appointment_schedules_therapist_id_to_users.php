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
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropForeign(['therapist_id']);
        });

        $orphanCount = DB::table('appointment_schedules as a')
            ->leftJoin('therapist_profiles as tp', 'a.therapist_id', '=', 'tp.id')
            ->whereNull('tp.id')
            ->count();

        if ($orphanCount > 0) {
            throw new RuntimeException(
                "Cannot migrate appointment_schedules.therapist_id: {$orphanCount} row(s) reference a missing therapist profile.",
            );
        }

        DB::statement('
            UPDATE appointment_schedules AS a
            SET therapist_id = tp.user_id
            FROM therapist_profiles AS tp
            WHERE a.therapist_id = tp.id
        ');

        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->foreign('therapist_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropForeign(['therapist_id']);
        });

        DB::statement('
            UPDATE appointment_schedules AS a
            SET therapist_id = tp.id
            FROM therapist_profiles AS tp
            WHERE a.therapist_id = tp.user_id
        ');

        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->foreign('therapist_id')
                ->references('id')
                ->on('therapist_profiles')
                ->cascadeOnDelete();
        });
    }
};
