<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only history of appointment status changes (and hard deletes).
 *
 * appointment_schedule_id deliberately has no foreign key: appointments are
 * hard-deleted and their history must survive the row. therapist_id is kept
 * on each event so history of deleted appointments stays tenant-scoped.
 * No backfill — history starts when this table is deployed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_status_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('appointment_schedule_id');
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 20);
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['appointment_schedule_id', 'occurred_at'], 'appt_status_events_appointment_occurred_idx');
            $table->index(['to_status', 'occurred_at'], 'appt_status_events_to_status_occurred_idx');
            $table->index(['therapist_id', 'occurred_at'], 'appt_status_events_therapist_occurred_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_status_events');
    }
};
