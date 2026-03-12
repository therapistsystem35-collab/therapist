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
        Schema::create('physical_health_status', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();
            $table->foreignId('physio_case_id')
                ->constrained('physio_cases')
                ->cascadeOnDelete();
            $table->text('digestive')->nullable();//encrypted
            $table->text('respiratory')->nullable();//encrypted
            $table->text('cardiovascular')->nullable();//encrypted
            $table->text('genitourinary')->nullable();//encrypted
            $table->text('sensory_motor')->nullable();//encrypted
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('physical_health_status');
    }
};
