<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Standardize roles to admin/therapist and add type for therapist specialization.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'type')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('type', 50)->nullable()->after('role');
        });

        // Migrate any non-standard roles: set client/specialist/doctor/physio to therapist with type
        $driver = Schema::getConnection()->getDriverName();
        $allowedRoles = ['admin', 'therapist'];
        $therapistTypes = ['physio'];

        DB::table('users')
            ->whereNotIn('role', $allowedRoles)
            ->update([
                'role' => 'therapist',
                'type' => 'physio',
            ]);

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'therapist') NOT NULL DEFAULT 'therapist'");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('type');
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'therapist', 'client') NOT NULL DEFAULT 'therapist'");
        }
    }
};
