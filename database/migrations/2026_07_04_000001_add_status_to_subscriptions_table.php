<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->string('status', 20)->default('active')->after('total_price');
            $table->index('status');
        });

        DB::table('subscriptions')
            ->whereNotNull('cancelled_at')
            ->update(['status' => 'cancelled']);

        $therapistIds = DB::table('subscriptions')
            ->distinct()
            ->pluck('therapist_id');

        foreach ($therapistIds as $therapistUserId) {
            $latestSubscriptionId = DB::table('subscriptions')
                ->where('therapist_id', $therapistUserId)
                ->orderByDesc('id')
                ->value('id');

            if ($latestSubscriptionId === null) {
                continue;
            }

            $profileEndsAt = DB::table('therapist_profiles')
                ->where('user_id', $therapistUserId)
                ->value('subscription_ends_at');

            $isExpired = $profileEndsAt !== null
                && now()->greaterThan(Carbon::parse((string) $profileEndsAt));

            DB::table('subscriptions')
                ->where('therapist_id', $therapistUserId)
                ->where('id', '!=', $latestSubscriptionId)
                ->where('status', 'active')
                ->update(['status' => 'expired']);

            if ($isExpired) {
                DB::table('subscriptions')
                    ->where('id', $latestSubscriptionId)
                    ->where('status', 'active')
                    ->update(['status' => 'expired']);
            }
        }
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });
    }
};
