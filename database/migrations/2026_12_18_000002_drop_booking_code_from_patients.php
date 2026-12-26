<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The booking code now lives on the patient account (2026_12_18_000001). Drops the per file column and its
 * unique index. The old per file codes are not carried over: patients use their account code.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('patients', 'booking_code')) {
            return;
        }

        Schema::table('patients', function (Blueprint $table): void {
            $table->dropUnique('patients_therapist_booking_code_unique');
            $table->dropColumn('booking_code');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('patients', 'booking_code')) {
            return;
        }

        Schema::table('patients', function (Blueprint $table): void {
            $table->string('booking_code', 32)->nullable()->after('file_no');
            $table->unique(['therapist_id', 'booking_code'], 'patients_therapist_booking_code_unique');
        });
    }
};
