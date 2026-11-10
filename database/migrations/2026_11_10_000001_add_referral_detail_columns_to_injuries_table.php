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
            $table->text('referral_diagnosis')->nullable()->after('general_health_status');
            $table->text('family_history')->nullable()->after('referral_diagnosis');
            $table->text('referral_medication')->nullable()->after('family_history');
        });
    }

    public function down(): void
    {
        Schema::table('injuries', function (Blueprint $table): void {
            $table->dropColumn([
                'referral_diagnosis',
                'family_history',
                'referral_medication',
            ]);
        });
    }
};
