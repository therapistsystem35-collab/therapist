<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_analytics_daily_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->date('snapshot_date');
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->boolean('active')->default(false);
            $table->boolean('paying')->default(false);
            $table->boolean('trial')->default(false);
            $table->unsignedInteger('patients')->default(0);
            $table->unsignedInteger('appointments')->default(0);
            $table->unsignedInteger('reminders_sent')->default(0);
            $table->unsignedInteger('reminders_failed')->default(0);
            $table->unsignedBigInteger('storage_bytes')->default(0);
            $table->jsonb('revenue_by_currency')->default('{}');
            $table->timestamps();

            $table->unique(['snapshot_date', 'therapist_id'], 'admin_analytics_daily_snapshot_unique');
            $table->index(['therapist_id', 'snapshot_date'], 'admin_analytics_daily_snapshot_therapist_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_analytics_daily_snapshots');
    }
};
