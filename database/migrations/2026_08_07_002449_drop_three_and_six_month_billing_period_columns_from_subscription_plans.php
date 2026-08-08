<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->dropColumn(['has_3_month', 'has_6_month']);
        });

        Schema::table('discount_subscription_plans', function (Blueprint $table): void {
            $table->dropColumn(['has_3_month', 'has_6_month']);
        });
    }

    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->boolean('has_3_month')->default(false)->after('has_1_month');
            $table->boolean('has_6_month')->default(false)->after('has_3_month');
        });

        Schema::table('discount_subscription_plans', function (Blueprint $table): void {
            $table->boolean('has_3_month')->default(false)->after('has_1_month');
            $table->boolean('has_6_month')->default(false)->after('has_3_month');
        });
    }
};
