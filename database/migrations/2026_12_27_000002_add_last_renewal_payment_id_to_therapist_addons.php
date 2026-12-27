<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The paid renewal payment that paid for the add-on's current period. A renewal now needs a paid renewal
 * payment newer than this one and records the one it used, so each payment renews one period only. Before,
 * any paid renewal ever made satisfied the check, and one payment renewed the add-on every month after.
 *
 * Backfill: a paid renewal payment raised before the current period started has already paid for a
 * period, so the newest such payment is marked as used. One raised during the current period stays free
 * to pay for the next.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_addons', function (Blueprint $table): void {
            $table->foreignId('last_renewal_payment_id')
                ->nullable()
                ->after('expiry_popup_acknowledged_at')
                ->constrained('addon_payments')
                ->nullOnDelete();
        });

        DB::statement(<<<'SQL'
            UPDATE therapist_addons AS ta
            SET last_renewal_payment_id = used.id
            FROM (
                SELECT ap.therapist_addon_id, MAX(ap.id) AS id
                FROM addon_payments AS ap
                JOIN therapist_addons AS t ON t.id = ap.therapist_addon_id
                WHERE ap.status = 'paid'
                  AND ap.notes = 'Renewal period — marked paid'
                  AND ap.created_at < t.started_at
                GROUP BY ap.therapist_addon_id
            ) AS used
            WHERE ta.id = used.therapist_addon_id
            SQL);
    }

    public function down(): void
    {
        Schema::table('therapist_addons', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('last_renewal_payment_id');
        });
    }
};
