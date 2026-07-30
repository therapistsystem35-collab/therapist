<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_neglected_cases_report_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_user_id')->constrained('users')->cascadeOnDelete();
            $table->date('report_month');
            $table->string('status', 20);
            $table->timestamp('started_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_type')->nullable();
            $table->timestamps();

            $table->unique(
                ['therapist_user_id', 'report_month'],
                'monthly_neglected_reports_therapist_month_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_neglected_cases_report_deliveries');
    }
};
