<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->boolean('whatsapp_reminders_enabled')->default(true)->after('plans_purchase_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->dropColumn('whatsapp_reminders_enabled');
        });
    }
};
