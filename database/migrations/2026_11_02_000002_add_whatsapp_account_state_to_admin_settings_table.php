<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What Meta last reported about the WhatsApp sender: the daily messaging limit (webhook) and the
 * quality rating (whatsapp:check-quality). Null until Meta reports one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->unsignedInteger('whatsapp_messaging_limit')->nullable()->after('whatsapp_reminders_enabled');
            $table->string('whatsapp_quality_rating', 10)->nullable()->after('whatsapp_messaging_limit');
            $table->timestamp('whatsapp_account_checked_at')->nullable()->after('whatsapp_quality_rating');
        });
    }

    public function down(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->dropColumn(['whatsapp_messaging_limit', 'whatsapp_quality_rating', 'whatsapp_account_checked_at']);
        });
    }
};
