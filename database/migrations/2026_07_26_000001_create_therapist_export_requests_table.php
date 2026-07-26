<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapist_export_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 32)->default('pending');
            $table->timestamp('requested_at');
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('r2_path')->nullable();
            $table->string('download_token')->nullable();
            $table->unsignedInteger('patient_count')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->index(['therapist_id', 'status'], 'idx_therapist_export_requests_therapist_status');
            $table->index(['status', 'expires_at'], 'idx_therapist_export_requests_status_expires');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_export_requests');
    }
};
