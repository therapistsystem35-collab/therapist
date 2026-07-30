<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->string('reminder_job_id')->nullable()->after('close_job_id');
            $table->timestamp('reminder_sent_at')->nullable()->after('reminder_job_id');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropColumn(['reminder_job_id', 'reminder_sent_at']);
        });
    }
};
