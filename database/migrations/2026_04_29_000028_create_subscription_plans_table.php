<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('price', 10, 2);
            $table->string('currency', 3)->default('USD');
            $table->enum('billing_cycle', ['monthly', 'quarterly', 'yearly']);

            // Feature limits
            $table->unsignedInteger('max_patients')->default(100);
            $table->unsignedInteger('max_documents')->default(1000);
            $table->unsignedInteger('max_templates')->default(20);
            $table->unsignedInteger('max_storage_mb')->default(1024);
            $table->unsignedInteger('max_workout_sessions_per_month')->default(1000);

            // Usual plan attributes
            $table->text('desc')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_plans');
    }
};
