<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\BackfillPatientBookingCodesAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HUS-90: the random booking code a returning patient types on the public booking page in place of the
 * file number. Adds only: a nullable column and a unique index per therapist. Then fills the empty codes
 * (BackfillPatientBookingCodesAction: only empty values, safe to repeat, also `php artisan
 * patients:backfill-booking-codes`). File numbers are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('patients', 'booking_code')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->string('booking_code', 32)->nullable()->after('file_no');
                $table->unique(['therapist_id', 'booking_code'], 'patients_therapist_booking_code_unique');
            });
        }

        app(BackfillPatientBookingCodesAction::class)->execute();
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropUnique('patients_therapist_booking_code_unique');
            $table->dropColumn('booking_code');
        });
    }
};
