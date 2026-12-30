<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ISNCSCI (ASIA) spinal cord injury exams of a case: one case has many exams. Raw scores are kept exactly as
 * entered (strings, with their * / ** markers; an empty cell is absent). Results are what the isncsci package
 * calculated in the browser for a completed exam, with the package version that produced them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_isncsci_exams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->date('exam_date');
            $table->foreignId('examiner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('examiner_name', 120);
            $table->string('status', 16)->default('draft');
            $table->jsonb('scores');
            $table->string('voluntary_anal_contraction', 4)->nullable();
            $table->string('deep_anal_pressure', 4)->nullable();
            $table->string('right_lowest_non_key_muscle', 4)->nullable();
            $table->string('left_lowest_non_key_muscle', 4)->nullable();
            $table->text('comments')->nullable();
            $table->jsonb('results')->nullable();
            $table->string('calculator_version', 32)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['injury_id', 'exam_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_isncsci_exams');
    }
};
