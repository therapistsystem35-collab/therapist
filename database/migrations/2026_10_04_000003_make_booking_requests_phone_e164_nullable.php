<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The purge job (spec 15.4.6) removes the phone number from final, not accepted requests 30 days
 * after they closed. Only `phone_hash` stays, for strikes and the blocklist. The column was
 * NOT NULL, so it has to allow null first.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE booking_requests ALTER COLUMN phone_e164 DROP NOT NULL');
    }

    public function down(): void
    {
        // A purged row has no number any more. An empty string keeps NOT NULL true without inventing data.
        DB::statement("UPDATE booking_requests SET phone_e164 = '' WHERE phone_e164 IS NULL");
        DB::statement('ALTER TABLE booking_requests ALTER COLUMN phone_e164 SET NOT NULL');
    }
};
