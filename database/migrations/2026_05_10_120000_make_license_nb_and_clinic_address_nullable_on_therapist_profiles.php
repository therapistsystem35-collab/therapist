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
        match (Schema::getConnection()->getDriverName()) {
            'pgsql' => $this->pgsqlUp(),
            'mysql', 'mariadb' => $this->mysqlUp(),
            'sqlite' => $this->sqliteUp(),
            default => throw new \RuntimeException(
                'Unsupported database driver for nullable license_nb/clinic_address migration.'
            ),
        };
    }

    public function down(): void
    {
        match (Schema::getConnection()->getDriverName()) {
            'pgsql' => $this->pgsqlDown(),
            'mysql', 'mariadb' => $this->mysqlDown(),
            'sqlite' => $this->sqliteDown(),
            default => throw new \RuntimeException(
                'Unsupported database driver for nullable license_nb/clinic_address rollback.'
            ),
        };
    }

    private function pgsqlUp(): void
    {
        DB::statement('ALTER TABLE therapist_profiles ALTER COLUMN license_nb DROP NOT NULL');
        DB::statement('ALTER TABLE therapist_profiles ALTER COLUMN clinic_address DROP NOT NULL');
    }

    private function pgsqlDown(): void
    {
        DB::statement('ALTER TABLE therapist_profiles ALTER COLUMN license_nb SET NOT NULL');
        DB::statement('ALTER TABLE therapist_profiles ALTER COLUMN clinic_address SET NOT NULL');
    }

    private function mysqlUp(): void
    {
        DB::statement('ALTER TABLE therapist_profiles MODIFY license_nb VARCHAR(255) NULL');
        DB::statement('ALTER TABLE therapist_profiles MODIFY clinic_address VARCHAR(255) NULL');
    }

    private function mysqlDown(): void
    {
        DB::statement('ALTER TABLE therapist_profiles MODIFY license_nb VARCHAR(255) NOT NULL');
        DB::statement('ALTER TABLE therapist_profiles MODIFY clinic_address VARCHAR(255) NOT NULL');
    }

    private function sqliteUp(): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::rename('therapist_profiles', 'therapist_profiles_old');

        // SQLite indexes live in a global namespace; the renamed table keeps
        // the original index name. Drop it before recreating so the new
        // table can register the same `unique()` index name.
        DB::statement('DROP INDEX IF EXISTS therapist_profiles_user_id_unique');

        Schema::create('therapist_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('type', ['Physical Therapist']);
            $table->string('license_nb')->nullable();
            $table->string('phone');
            $table->date('dob');
            $table->string('clinic_address')->nullable();
            $table->timestamps();
        });

        DB::statement(
            'INSERT INTO therapist_profiles (id, user_id, type, license_nb, phone, dob, clinic_address, created_at, updated_at)
             SELECT id, user_id, type, license_nb, phone, dob, clinic_address, created_at, updated_at
             FROM therapist_profiles_old'
        );

        Schema::drop('therapist_profiles_old');

        Schema::enableForeignKeyConstraints();
    }

    private function sqliteDown(): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::rename('therapist_profiles', 'therapist_profiles_old');

        // See sqliteUp() — drop renamed table's index so the same name can be reused.
        DB::statement('DROP INDEX IF EXISTS therapist_profiles_user_id_unique');

        Schema::create('therapist_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('type', ['Physical Therapist']);
            $table->string('license_nb');
            $table->string('phone');
            $table->date('dob');
            $table->string('clinic_address');
            $table->timestamps();
        });

        DB::statement(
            'INSERT INTO therapist_profiles (id, user_id, type, license_nb, phone, dob, clinic_address, created_at, updated_at)
             SELECT id, user_id, type, license_nb, phone, dob, clinic_address, created_at, updated_at
             FROM therapist_profiles_old'
        );

        Schema::drop('therapist_profiles_old');

        Schema::enableForeignKeyConstraints();
    }
};
