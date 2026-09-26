<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_agent_brief_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('request_limit');
            $table->string('status', 16);
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_agent_brief_limits');
    }
};
