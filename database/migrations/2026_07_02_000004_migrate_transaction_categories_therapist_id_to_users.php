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
        Schema::table('transaction_categories', function (Blueprint $table): void {
            $table->dropForeign(['therapist_id']);
        });

        $orphanCount = DB::table('transaction_categories as tc')
            ->leftJoin('therapist_profiles as tp', 'tc.therapist_id', '=', 'tp.id')
            ->whereNotNull('tc.therapist_id')
            ->whereNull('tp.id')
            ->count();

        if ($orphanCount > 0) {
            throw new RuntimeException(
                "Cannot migrate transaction_categories.therapist_id: {$orphanCount} row(s) reference a missing therapist profile.",
            );
        }

        DB::statement('
            UPDATE transaction_categories AS tc
            SET therapist_id = tp.user_id
            FROM therapist_profiles AS tp
            WHERE tc.therapist_id IS NOT NULL
              AND tc.therapist_id = tp.id
        ');

        Schema::table('transaction_categories', function (Blueprint $table): void {
            $table->foreign('therapist_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transaction_categories', function (Blueprint $table): void {
            $table->dropForeign(['therapist_id']);
        });

        DB::statement('
            UPDATE transaction_categories AS tc
            SET therapist_id = tp.id
            FROM therapist_profiles AS tp
            WHERE tc.therapist_id IS NOT NULL
              AND tc.therapist_id = tp.user_id
        ');

        Schema::table('transaction_categories', function (Blueprint $table): void {
            $table->foreign('therapist_id')
                ->references('id')
                ->on('therapist_profiles')
                ->cascadeOnDelete();
        });
    }
};
