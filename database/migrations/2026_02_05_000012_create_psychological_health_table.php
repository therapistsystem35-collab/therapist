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
        Schema::create('psychological_health', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();
            $table->foreignId('physio_case_id')
                ->constrained('physio_cases')//encrypted
                ->cascadeOnDelete();
            $table->text('depression')->nullable();//encrypted
            $table->text('stress')->nullable();//encrypted
            $table->text('anxiety')->nullable();//encrypted
            $table->text('behavioral_notes')->nullable();//encrypted
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('psychological_health');
    }
};
