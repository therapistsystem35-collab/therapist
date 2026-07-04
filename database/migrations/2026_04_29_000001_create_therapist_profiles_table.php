<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapist_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('type', ['Physical Therapist']);
            $table->string('license_nb')->nullable();
            $table->string('clinic_address')->nullable();
            $table->unsignedBigInteger('storage_used_bytes')->default(0);
            $table->string('currency')->default('USD');
            $table->decimal('lbp_rate', 15, 2)->unsigned()->default(90000);
            $table->timestamp('subscription_ends_at')->nullable();
            $table->unsignedInteger('max_patients')->nullable();
            $table->unsignedInteger('max_storage')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_profiles');
    }
};
