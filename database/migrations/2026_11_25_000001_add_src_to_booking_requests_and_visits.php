<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a visit to the booking link came from (v1.8): whatsapp, instagram, qr or direct.
 *
 * `booking_requests.src` is nullable, so every row that exists reads as "unknown" and nothing is
 * backfilled. `booking_link_visits` keeps one counter per therapist per day, now per source: the old
 * rows get `direct`, and the unique key becomes (therapist_id, date, src). Still no IP, no cookie
 * and no personal data on the counter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->string('src', 16)->nullable()->after('utm');
        });

        Schema::table('booking_link_visits', function (Blueprint $table): void {
            $table->string('src', 16)->default('direct')->after('date');
        });

        Schema::table('booking_link_visits', function (Blueprint $table): void {
            $table->dropUnique(['therapist_id', 'date']);
            $table->unique(['therapist_id', 'date', 'src']);
        });
    }

    public function down(): void
    {
        // Several sources per day fold back into one counter before the old key returns.
        DB::statement('UPDATE booking_link_visits v SET visits = s.total FROM (
            SELECT MIN(id) AS keep_id, SUM(visits) AS total FROM booking_link_visits GROUP BY therapist_id, date
        ) s WHERE v.id = s.keep_id');
        DB::statement('DELETE FROM booking_link_visits WHERE id NOT IN (SELECT MIN(id) FROM booking_link_visits GROUP BY therapist_id, date)');

        Schema::table('booking_link_visits', function (Blueprint $table): void {
            $table->dropUnique(['therapist_id', 'date', 'src']);
            $table->unique(['therapist_id', 'date']);
            $table->dropColumn('src');
        });

        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn('src');
        });
    }
};
