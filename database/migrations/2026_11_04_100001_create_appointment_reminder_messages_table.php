<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per appointment reminder sent through Meta WhatsApp (one per reminder job: deferrals and
 * retries of the same job reuse it), for the admin WhatsApp Reminders page. Names, the file number
 * and the location are snapshots taken at send time, plain so they can be searched. The phone, the
 * rendered message and its parameters are encrypted at rest. Status timestamps are first seen, so
 * a late webhook never overwrites an earlier one. Backfill rows (source = backfill) have no text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_reminder_messages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('correlation_id')->unique();
            $table->string('source', 10)->default('live');
            $table->string('backfill_key', 191)->nullable()->unique();
            $table->foreignId('appointment_schedule_id')->nullable()->constrained('appointment_schedules')->nullOnDelete();
            $table->string('job_id', 64)->nullable();
            $table->foreignId('therapist_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('therapist_name', 191)->nullable();
            $table->string('practice_name', 191)->nullable();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->string('patient_name', 191)->nullable();
            $table->string('patient_file_no', 40)->nullable();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_kind', 10)->nullable();
            $table->string('recipient_name', 191)->nullable();
            $table->text('recipient_phone')->nullable();
            $table->char('recipient_hash', 64)->nullable();
            $table->string('recipient_masked', 32)->nullable();
            $table->date('appointment_date')->nullable();
            $table->time('appointment_time')->nullable();
            $table->string('appointment_timezone', 64)->nullable();
            $table->string('location_type', 20)->nullable();
            $table->foreignId('therapist_location_id')->nullable()->constrained('therapist_locations')->nullOnDelete();
            $table->string('location_label', 255)->nullable();
            $table->string('provider', 20)->default('meta');
            $table->string('template', 64);
            $table->string('language', 10)->nullable();
            $table->char('template_copy_version', 64)->nullable();
            $table->text('rendered_text')->nullable();
            $table->text('body_parameters')->nullable();
            $table->json('message_frame')->nullable();
            $table->string('wamid', 191)->nullable()->unique();
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('deferrals')->default(0);
            $table->timestamp('occurred_at');
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_reason', 40)->nullable();
            $table->timestamp('last_status_at')->nullable();
            $table->string('error_code', 32)->nullable();
            $table->string('error_title', 255)->nullable();
            $table->text('error_message')->nullable();
            $table->text('error_details')->nullable();
            $table->string('pricing_category', 40)->nullable();
            $table->string('pricing_model', 40)->nullable();
            $table->string('pricing_type', 40)->nullable();
            $table->boolean('billable')->nullable();
            $table->string('conversation_origin', 40)->nullable();
            $table->timestamps();

            $table->index('occurred_at', 'arm_occurred_index');
            $table->index(['therapist_id', 'occurred_at'], 'arm_therapist_occurred_index');
            $table->index(['status', 'occurred_at'], 'arm_status_occurred_index');
            $table->index(['template', 'occurred_at'], 'arm_template_occurred_index');
            $table->index('error_code', 'arm_error_code_index');
            $table->index(['appointment_schedule_id', 'job_id'], 'arm_appointment_job_index');
            $table->index('recipient_hash', 'arm_recipient_hash_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_reminder_messages');
    }
};
