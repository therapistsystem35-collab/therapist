<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-therapist online booking configuration (spec 16.1).
 *
 * One row per therapist. Defaults mirror spec 5.1 exactly, so a therapist who
 * enables booking without touching anything else gets the documented behaviour.
 * `slot_step_min` is nullable: null means "equal to the session length".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('slug', 50)->unique();
            $table->smallInteger('new_duration_min')->default(60);
            $table->smallInteger('returning_duration_min')->default(45);
            $table->smallInteger('buffer_min')->default(0);
            $table->smallInteger('slot_step_min')->nullable();
            $table->smallInteger('min_notice_hours')->default(3);
            $table->smallInteger('horizon_days')->default(30);
            $table->smallInteger('daily_cap')->nullable();
            $table->string('approval_mode', 20)->default('manual');
            $table->smallInteger('response_window_hours')->default(24);
            $table->smallInteger('cancel_cutoff_hours')->default(12);
            $table->smallInteger('strike_limit')->default(2);
            $table->smallInteger('max_upcoming_per_phone')->default(2);
            $table->boolean('intake_enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_settings');
    }
};
