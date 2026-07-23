<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->jsonb('features')->nullable()->after('duration_days');
        });

        foreach (SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName() as $name => $features) {
            DB::table('subscription_plans')
                ->where('name', $name)
                ->update(['features' => json_encode($features, JSON_THROW_ON_ERROR)]);
        }
    }

    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->dropColumn('features');
        });
    }
};
