<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('account_activated')->default(false)->after('is_active');
            $table->text('phone_number')->nullable()->after('email');
            $table->timestamp('activated_at')->nullable()->after('account_activated');
            $table->string('otp_code', 255)->nullable()->after('activated_at');
            $table->timestamp('otp_expires_at')->nullable()->after('otp_code');
            $table->unsignedInteger('otp_attempts')->default(0)->after('otp_expires_at');
        });

        Schema::table('patient_therapist_visits', function (Blueprint $table) {
            $table->string('invite_status', 20)->nullable()->after('is_active');
            $table->timestamp('invited_at')->nullable()->after('invite_status');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->softDeletes();
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropSoftDeletes();
        });

        Schema::table('patient_therapist_visits', function (Blueprint $table) {
            $table->dropColumn(['invite_status', 'invited_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'account_activated',
                'phone_number',
                'activated_at',
                'otp_code',
                'otp_expires_at',
                'otp_attempts',
            ]);
        });
    }
};
