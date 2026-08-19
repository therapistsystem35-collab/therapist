<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->unsignedInteger('activation_sends_per_therapist_per_hour')->default(30)->after('expiry_reminders');
            $table->unsignedInteger('activation_sends_per_patient_per_15min')->default(3)->after('activation_sends_per_therapist_per_hour');
        });
    }

    public function down(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'activation_sends_per_therapist_per_hour',
                'activation_sends_per_patient_per_15min',
            ]);
        });
    }
};
