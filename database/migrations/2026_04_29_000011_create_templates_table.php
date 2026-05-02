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
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->text('desc')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['therapist_id', 'is_default']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('templates');
    }
};
