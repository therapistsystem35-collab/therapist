<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One live file per person per therapist, instead of one file ever (online booking spec 11.1 step 4.2.1,
 * edge 35). Accepting a booking may now "Create new file" next to a soft deleted one, which the old
 * constraint refused because it counted removed rows too. Live rows stay unique under the same name, so
 * PatientUniqueConstraint and the race handling in PatientRepository::createPatientRecord() still apply.
 *
 * No row is changed. down() puts the full constraint back, and fails on purpose while a person has a live
 * file and a removed one with the same therapist: resolve those rows by hand before rolling back.
 */
return new class extends Migration
{
    private const string INDEX = 'patients_user_therapist_unique';

    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropUnique(self::INDEX);
        });

        DB::statement('CREATE UNIQUE INDEX '.self::INDEX.' ON patients (user_id, therapist_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX '.self::INDEX);

        Schema::table('patients', function (Blueprint $table): void {
            $table->unique(['user_id', 'therapist_id'], self::INDEX);
        });
    }
};
