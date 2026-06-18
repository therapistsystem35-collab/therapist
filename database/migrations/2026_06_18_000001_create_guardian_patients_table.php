<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardian_patients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guardian_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('relationship');
            $table->timestamps();
            $table->unique(['guardian_user_id', 'patient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_patients');
    }
};
