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
        Schema::create('social_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();
            $table->foreignId('physio_case_id')
                ->constrained('physio_cases')//encrypted
                ->cascadeOnDelete();
            $table->text('family_support')->nullable();//encrypted
            $table->text('social_support')->nullable();//encrypted
            $table->text('financial_resources')->nullable();//encrypted
            $table->text('other_resources')->nullable();//encrypted
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('social_resources');
    }
};
