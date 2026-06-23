<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropForeign(['plan_id']);
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->foreignId('plan_id')->nullable()->change();
            $table->foreign('plan_id')
                ->references('id')
                ->on('subscription_plans')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropForeign(['plan_id']);
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->foreignId('plan_id')->nullable(false)->change();
            $table->foreign('plan_id')
                ->references('id')
                ->on('subscription_plans')
                ->cascadeOnDelete();
        });
    }
};
