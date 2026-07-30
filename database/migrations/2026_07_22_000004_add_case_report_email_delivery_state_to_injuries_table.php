<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injuries', function (Blueprint $table): void {
            $table->uuid('report_email_delivery_token')->nullable()->unique();
            $table->timestamp('report_email_queued_at')->nullable();
            $table->timestamp('report_emailed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('injuries', function (Blueprint $table): void {
            $table->dropUnique(['report_email_delivery_token']);
            $table->dropColumn([
                'report_email_delivery_token',
                'report_email_queued_at',
                'report_emailed_at',
            ]);
        });
    }
};
