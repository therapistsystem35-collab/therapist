<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->nullable()
                ->constrained('therapist_profiles')->cascadeOnDelete();
            $table->string('type'); // 'income' | 'expense'
            $table->string('name');
            $table->timestamps();

            $table->index(['therapist_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_categories');
    }
};
