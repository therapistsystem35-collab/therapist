<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injuries', function (Blueprint $table): void {
            $table->string('referred_by_dr')->nullable()->after('title');
            $table->date('date_of_referral')->nullable()->after('referred_by_dr');
            $table->text('chief_complaint')->nullable()->after('date_of_referral');
            $table->text('past_medical_history')->nullable()->after('chief_complaint');
            $table->text('general_health_status')->nullable()->after('past_medical_history');
            $table->text('activities_personal')->nullable()->after('general_health_status');
            $table->text('activities_work')->nullable()->after('activities_personal');
            $table->text('activities_devices')->nullable()->after('activities_work');
        });
    }

    public function down(): void
    {
        Schema::table('injuries', function (Blueprint $table): void {
            $table->dropColumn([
                'referred_by_dr',
                'date_of_referral',
                'chief_complaint',
                'past_medical_history',
                'general_health_status',
                'activities_personal',
                'activities_work',
                'activities_devices',
            ]);
        });
    }
};
