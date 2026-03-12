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
        Schema::create('lifestyle', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();
            $table->foreignId('physio_case_id')
                ->constrained('physio_cases')//encrypted
                ->cascadeOnDelete();
            $table->string('smoking')->nullable();
            $table->string('smoking_frequency')->nullable();
            $table->string('alcohol')->nullable();
            $table->text('nutrition')->nullable();
            $table->text('sports')->nullable();
            $table->string('occupation')->nullable();
            $table->string('housing_type')->nullable();
            $table->string('living_with')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lifestyle');
    }
};
