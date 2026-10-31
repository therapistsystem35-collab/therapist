<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The map and contact button codes in WhatsApp appointment messages (/map/{code}, /contact/{code}).
 * Only the sha256 of the code is stored. The location is the one the message was built with, so
 * the link opens the place the patient was told about. Rows expire 7 days after the appointment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_link_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_schedule_id')->constrained('appointment_schedules')->cascadeOnDelete();
            $table->foreignId('therapist_location_id')->nullable()->constrained('therapist_locations')->nullOnDelete();
            $table->string('purpose', 10);
            $table->char('code_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['appointment_schedule_id', 'purpose']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_link_codes');
    }
};
