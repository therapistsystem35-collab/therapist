<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->foreignId('patient_id')
                ->nullable()
                ->after('therapist_id')
                ->constrained('patients')
                ->nullOnDelete();
            $table->date('session_date')
                ->nullable()
                ->after('transaction_date');
        });

        DB::statement('
            CREATE INDEX transactions_therapist_patient_session_date_index
            ON transactions (therapist_id, patient_id, session_date)
        ');

        // Best-effort backfill of session_date from legacy description pattern.
        DB::statement("
            UPDATE transactions
            SET session_date = SUBSTRING(description FROM '(\\d{4}-\\d{2}-\\d{2})\\s*$')::date
            WHERE description LIKE 'Session fee — %'
              AND session_date IS NULL
              AND description ~ '\\d{4}-\\d{2}-\\d{2}\\s*$'
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS transactions_therapist_patient_session_date_index');

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('patient_id');
            $table->dropColumn('session_date');
        });
    }
};
