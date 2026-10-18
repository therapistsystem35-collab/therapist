<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds subscription-state flags and per-day event counters. Existing rows keep
 * their values; new columns default to zero/false and `state_captured` stays
 * false for them, so readers can ignore state columns they never measured.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_analytics_daily_snapshots', function (Blueprint $table): void {
            $table->boolean('state_captured')->default(false);
            $table->boolean('complimentary')->default(false);
            $table->boolean('in_grace')->default(false);
            $table->boolean('expiring_7')->default(false);
            $table->boolean('expiring_30')->default(false);
            $table->boolean('cancelled')->default(false);
            $table->boolean('seen')->default(false);
            $table->unsignedInteger('new_patients')->default(0);
            $table->unsignedInteger('cases_opened')->default(0);
            $table->unsignedInteger('sessions_confirmed')->default(0);
            $table->unsignedInteger('sessions_auto')->default(0);
            $table->unsignedInteger('sessions_missed')->default(0);
            $table->unsignedInteger('sessions_cancelled')->default(0);
            $table->unsignedInteger('wa_sent')->default(0);
            $table->unsignedInteger('wa_delivered')->default(0);
            $table->unsignedInteger('wa_failed')->default(0);
            $table->jsonb('wa_by_template')->default('{}');
            $table->unsignedInteger('ai_requests')->default(0);
            $table->unsignedInteger('ai_failed')->default(0);
            $table->unsignedBigInteger('ai_tokens')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('admin_analytics_daily_snapshots', function (Blueprint $table): void {
            $table->dropColumn([
                'state_captured', 'complimentary', 'in_grace', 'expiring_7', 'expiring_30', 'cancelled', 'seen',
                'new_patients', 'cases_opened', 'sessions_confirmed', 'sessions_auto', 'sessions_missed', 'sessions_cancelled',
                'wa_sent', 'wa_delivered', 'wa_failed', 'wa_by_template', 'ai_requests', 'ai_failed', 'ai_tokens',
            ]);
        });
    }
};
