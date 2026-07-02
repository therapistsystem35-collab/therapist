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
        Schema::table('patient_therapist_visits', function (Blueprint $table): void {
            $table->dropForeign(['therapist_id']);
        });

        $orphanCount = DB::table('patient_therapist_visits as ptv')
            ->leftJoin('therapist_profiles as tp', 'ptv.therapist_id', '=', 'tp.id')
            ->whereNull('tp.id')
            ->count();

        if ($orphanCount > 0) {
            throw new RuntimeException(
                "Cannot migrate patient_therapist_visits.therapist_id: {$orphanCount} row(s) reference a missing therapist profile.",
            );
        }

        DB::statement('
            UPDATE patient_therapist_visits AS ptv
            SET therapist_id = tp.user_id
            FROM therapist_profiles AS tp
            WHERE ptv.therapist_id = tp.id
        ');

        Schema::table('patient_therapist_visits', function (Blueprint $table): void {
            $table->foreign('therapist_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('patient_therapist_visits', function (Blueprint $table): void {
            $table->dropForeign(['therapist_id']);
        });

        DB::statement('
            UPDATE patient_therapist_visits AS ptv
            SET therapist_id = tp.id
            FROM therapist_profiles AS tp
            WHERE ptv.therapist_id = tp.user_id
        ');

        Schema::table('patient_therapist_visits', function (Blueprint $table): void {
            $table->foreign('therapist_id')
                ->references('id')
                ->on('therapist_profiles')
                ->cascadeOnDelete();
        });
    }
};
