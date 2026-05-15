<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->text('desc')->nullable();
            $table->boolean('is_default')->default(false);
            $table->enum('type', ['system', 'custom'])->default('custom');
            $table->enum('level', ['patient', 'case', 'session'])->default('case');
            $table->timestamps();

            $table->index(['therapist_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('templates');
    }
};
