<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_export_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('export_type', 64);
            $table->json('payload');
            $table->string('status', 32)->default('pending');
            $table->timestamp('requested_at');
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('r2_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->index(['patient_user_id', 'status'], 'idx_patient_export_requests_patient_status');
            $table->index(['status', 'expires_at'], 'idx_patient_export_requests_status_expires');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_export_requests');
    }
};
