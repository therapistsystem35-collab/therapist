<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec v1.2 schema delta. The T1 migrations already ran on the dev and test
 * databases, so this is a new migration and the T1 files stay as they were.
 *
 * - booking_settings: approval_mode goes (the rule is fixed now: verified
 *   returning patients are confirmed directly, new patients wait), notify_email
 *   arrives (spec 5.5).
 * - booking_requests: the public form no longer asks for DOB, gender, email or
 *   "how did you hear", so those columns go. confirmed_directly arrives, and
 *   expires_at becomes nullable because a direct confirm never sits pending.
 *
 * Only booking tables are touched. They hold no real data: the feature has no
 * public route yet and BOOKING_ENABLED is off everywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_settings', function (Blueprint $table): void {
            $table->dropColumn('approval_mode');
            $table->boolean('notify_email')->default(true);
        });

        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn(['dob', 'gender', 'email', 'heard_from']);
            $table->boolean('confirmed_directly')->default(false);
        });

        DB::statement('ALTER TABLE booking_requests ALTER COLUMN expires_at DROP NOT NULL');
    }

    public function down(): void
    {
        // A direct confirm row has no expiry. Give it one before NOT NULL returns,
        // so a rollback cannot fail on data written under v1.2.
        DB::statement('UPDATE booking_requests SET expires_at = created_at WHERE expires_at IS NULL');
        DB::statement('ALTER TABLE booking_requests ALTER COLUMN expires_at SET NOT NULL');

        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn('confirmed_directly');
            $table->text('dob')->nullable();
            $table->string('gender', 20)->nullable();
            $table->text('email')->nullable();
            $table->string('heard_from', 100)->nullable();
        });

        Schema::table('booking_settings', function (Blueprint $table): void {
            $table->dropColumn('notify_email');
            $table->string('approval_mode', 20)->default('manual');
        });
    }
};
