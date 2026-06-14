<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')
                ->constrained('therapist_profiles')->cascadeOnDelete();
            $table->foreignId('transaction_category_id')
                ->constrained('transaction_categories')->restrictOnDelete();
            $table->string('type'); // 'income' | 'expense' — denormalized for fast SUM queries
            $table->string('description')->nullable();
            $table->decimal('amount', 10, 2);
            $table->date('transaction_date');
            $table->timestamps();

            $table->index(['therapist_id', 'transaction_date']);
            $table->index(['therapist_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
