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
        Schema::table('guardian_patients', function (Blueprint $table): void {
            $table->timestamp('revoked_at')->nullable()->after('relationship');
            $table->foreignId('revoked_by_user_id')
                ->nullable()
                ->after('revoked_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->string('revocation_reason')->nullable()->after('revoked_by_user_id');
        });

        Schema::table('guardian_patients', function (Blueprint $table): void {
            $table->dropUnique(['guardian_user_id', 'patient_id']);
        });

        DB::statement(
            'CREATE UNIQUE INDEX guardian_patients_active_unique ON guardian_patients (guardian_user_id, patient_id) WHERE revoked_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS guardian_patients_active_unique');

        Schema::table('guardian_patients', function (Blueprint $table): void {
            $table->unique(['guardian_user_id', 'patient_id']);
        });

        Schema::table('guardian_patients', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('revoked_by_user_id');
            $table->dropColumn(['revoked_at', 'revocation_reason']);
        });
    }
};
