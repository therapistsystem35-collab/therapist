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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->date('date_of_birth')->nullable();
            $table->string('gender')->nullable();
            $table->string('nationality')->nullable();
            $table->string('blood_type')->nullable();
            $table->text('address')->nullable();
            $table->string('email')->nullable()->unique();
            $table->string('phone', 20)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->enum('role', ['admin', 'therapist', 'patient'])->default('therapist');
            $table->boolean('is_active')->default(true);
            $table->boolean('account_activated')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('portal_enabled_at')->nullable();
            $table->boolean('is_temporary_password')->default(false);
            $table->string('otp_code', 255)->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->unsignedInteger('otp_attempts')->default(0);
            $table->integer('login_attempts')->default(0);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        DB::statement('CREATE INDEX idx_users_last_name_lower ON users (LOWER(last_name))');
        DB::statement('CREATE INDEX idx_users_first_name_lower ON users (LOWER(first_name))');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_users_last_name_lower');
        DB::statement('DROP INDEX IF EXISTS idx_users_first_name_lower');

        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
