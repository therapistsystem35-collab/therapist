<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('max_patients')->default(100);
            $table->unsignedInteger('max_storage_mb')->default(1024);
            $table->text('desc')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('has_1_month')->default(false);
            $table->boolean('has_3_month')->default(false);
            $table->boolean('has_6_month')->default(false);
            $table->boolean('has_12_month')->default(false);
            $table->timestamps();
        });

        Schema::create('discount_subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_plan_id')
                ->constrained('subscription_plans')
                ->cascadeOnDelete();
            $table->boolean('has_1_month')->default(false);
            $table->boolean('has_3_month')->default(false);
            $table->boolean('has_6_month')->default(false);
            $table->boolean('has_12_month')->default(false);
            $table->boolean('is_active')->default(true);
            $table->date('expiry_date')->nullable();
            $table->string('discount_type');
            $table->decimal('discount_value', 10, 2);
            $table->timestamps();

            $table->index(['subscription_plan_id', 'is_active']);
            $table->index('expiry_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_subscription_plans');
        Schema::dropIfExists('subscription_plans');
    }
};
