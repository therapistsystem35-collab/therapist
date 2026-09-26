<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_agent_briefs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('injury_id')->unique()->constrained('injuries')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16);
            $table->string('safety_attention', 16)->nullable();
            $table->json('attached_document_names')->nullable();
            $table->json('request1_tool_calls')->nullable();
            $table->longText('brief_markdown')->nullable();
            $table->longText('brief_sections')->nullable();
            $table->string('failed_message')->nullable();
            $table->timestamps();

            $table->index(['therapist_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_agent_briefs');
    }
};
