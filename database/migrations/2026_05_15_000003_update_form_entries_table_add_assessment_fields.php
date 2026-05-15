<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_entries', function (Blueprint $table): void {
            $table->unsignedBigInteger('injury_id')
                ->nullable()
                ->change();

            $table->unsignedBigInteger('template_id')
                ->nullable()
                ->after('id');
            $table->foreign('template_id')
                ->references('id')
                ->on('templates')
                ->nullOnDelete();

            $table->unsignedBigInteger('patient_user_id')
                ->nullable()
                ->after('template_id');
            $table->foreign('patient_user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->unsignedBigInteger('session_id')
                ->nullable()
                ->after('injury_id');
            $table->foreign('session_id')
                ->references('id')
                ->on('workout_sessions')
                ->nullOnDelete();

            $table->unsignedBigInteger('therapist_id')
                ->nullable()
                ->after('session_id');
            $table->foreign('therapist_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->timestamp('filled_at')
                ->nullable()
                ->after('therapist_id');
        });
    }

    public function down(): void
    {
        Schema::table('form_entries', function (Blueprint $table): void {
            $table->dropForeign(['template_id']);
            $table->dropForeign(['patient_user_id']);
            $table->dropForeign(['session_id']);
            $table->dropForeign(['therapist_id']);
            $table->dropColumn([
                'template_id',
                'patient_user_id',
                'session_id',
                'therapist_id',
                'filled_at',
            ]);

            $table->unsignedBigInteger('injury_id')
                ->nullable(false)
                ->change();
        });
    }
};
