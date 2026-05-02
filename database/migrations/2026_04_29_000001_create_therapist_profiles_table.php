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
        Schema::create('therapist_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('fullname');
            $table->enum('type', ['Physical Therapist', 'psychologists', 'psychiatrists']);
            $table->string('license_nb');
            $table->date('lisence_expiry');
            $table->string('phone');
            $table->date('dob');
            $table->string('highest_degree');
            $table->string('university');
            $table->unsignedInteger('years_experience');
            $table->string('clinic_name');
            $table->string('clinic_address');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('therapist_profiles');
    }
};
