<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->timestamp('referral_gift_granted_at')->nullable()->after('plan_expiry_popup_acknowledged_at');
            $table->timestamp('referral_gift_popup_acknowledged_at')->nullable()->after('referral_gift_granted_at');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->dropColumn([
                'referral_gift_granted_at',
                'referral_gift_popup_acknowledged_at',
            ]);
        });
    }
};
