<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('injuries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('templates')->nullOnDelete();
            $table->string('title')->nullable();
            $table->text('diagnose')->nullable();
            $table->string('injury_type')->nullable();
            $table->string('body_area')->nullable();
            $table->string('severity')->nullable();
            $table->text('cause')->nullable();
            $table->date('injury_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('report_generated_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'therapist_id']);
            $table->index(['template_id', 'status']);
            $table->index(['user_id', 'status'], 'idx_injuries_user_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('injuries');
    }
};
