<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_agent_brief_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('case_agent_brief_id')->constrained('case_agent_briefs')->cascadeOnDelete();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->string('label', 32);
            $table->string('model', 64);
            $table->string('status', 16);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->default(0);
            $table->longText('request_messages')->nullable();
            $table->longText('response_body')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['therapist_id', 'created_at']);
            $table->index(['case_agent_brief_id', 'label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_agent_brief_requests');
    }
};
