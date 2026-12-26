<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Only the platform admin blocks numbers, for one therapist or for all of them.
 *
 * `therapist_id` null means every therapist. `reason`, `blocked_by` and `created_at` say why, who and
 * when. `phone` is the number encrypted at rest so the admin page can show it; rows a therapist made
 * before this change keep only their last three digits. Those rows stay: they were made by hand.
 * Blocks that came only from missed visits were never stored, so dropping the strike rule lifts them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_blocked_phones', function (Blueprint $table): void {
            $table->dropUnique('booking_blocked_phones_therapist_phone_unique');
        });

        Schema::table('booking_blocked_phones', function (Blueprint $table): void {
            $table->unsignedBigInteger('therapist_id')->nullable()->change();
            $table->text('phone')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // NULLs never collide in a plain unique index, so the two scopes get one each.
        DB::statement('CREATE UNIQUE INDEX booking_blocked_phones_therapist_phone_unique ON booking_blocked_phones (therapist_id, phone_hash) WHERE therapist_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX booking_blocked_phones_global_phone_unique ON booking_blocked_phones (phone_hash) WHERE therapist_id IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS booking_blocked_phones_global_phone_unique');
        DB::statement('DROP INDEX IF EXISTS booking_blocked_phones_therapist_phone_unique');
        DB::table('booking_blocked_phones')->whereNull('therapist_id')->delete();

        Schema::table('booking_blocked_phones', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('blocked_by');
            $table->dropColumn(['phone', 'reason']);
            $table->unsignedBigInteger('therapist_id')->nullable(false)->change();
            $table->unique(['therapist_id', 'phone_hash'], 'booking_blocked_phones_therapist_phone_unique');
        });
    }
};
