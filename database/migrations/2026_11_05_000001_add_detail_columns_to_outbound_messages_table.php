<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the admin WhatsApp Messages page shows for every message type: Meta's error message and
 * details, pricing, the last status time and button taps. backfill_key marks a row the
 * whatsapp:backfill-log command inserted from another record (insert once). Additive and nullable
 * only: existing rows are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_messages', function (Blueprint $table): void {
            $table->text('error_message')->nullable()->after('error_title');
            $table->text('error_details')->nullable()->after('error_message');
            $table->string('pricing_category', 40)->nullable()->after('error_details');
            $table->boolean('billable')->nullable()->after('pricing_category');
            $table->timestamp('last_status_at')->nullable()->after('failed_at');
            $table->unsignedSmallInteger('button_taps')->nullable()->after('last_status_at');
            $table->string('last_button_text', 255)->nullable()->after('button_taps');
            $table->timestamp('last_button_at')->nullable()->after('last_button_text');
            $table->string('backfill_key', 191)->nullable()->unique()->after('provider_sid');
        });
    }

    public function down(): void
    {
        Schema::table('outbound_messages', function (Blueprint $table): void {
            $table->dropUnique(['backfill_key']);
            $table->dropColumn([
                'error_message',
                'error_details',
                'pricing_category',
                'billable',
                'last_status_at',
                'button_taps',
                'last_button_text',
                'last_button_at',
                'backfill_key',
            ]);
        });
    }
};
