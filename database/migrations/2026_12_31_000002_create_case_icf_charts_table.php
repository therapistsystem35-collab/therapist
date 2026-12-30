<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ICF charts of a case (WHO International Classification of Functioning): one case has many, each dated, so a first
 * chart and a later one can be compared. `items` holds every item of the chart's six boxes as one encrypted JSON
 * list (clinical text, like the case's other notes); `notes` is encrypted too. Items prefilled from the case keep
 * only the name of the field they came from: a label, never a link to that field.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_icf_charts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->date('chart_date');
            $table->string('title', 120)->nullable();
            $table->text('items');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['injury_id', 'chart_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_icf_charts');
    }
};
