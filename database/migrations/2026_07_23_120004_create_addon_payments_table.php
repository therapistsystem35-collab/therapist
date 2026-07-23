<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addon_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_addon_id')->constrained('therapist_addons')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('currency', 8)->default('USD');
            $table->string('payment_provider', 64)->nullable();
            $table->string('transaction_id', 191)->nullable();
            $table->string('status', 32)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('invoice_number', 64)->nullable();
            $table->json('provider_response')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['therapist_addon_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_payments');
    }
};
