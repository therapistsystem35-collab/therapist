<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whish_payment_intents', function (Blueprint $table): void {
            $table->id();
            $table->string('external_id', 64)->unique();
            $table->string('purpose', 32);
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('USD');
            $table->string('status', 32)->default('created');
            $table->text('collect_url')->nullable();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('initiated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('context')->nullable();
            $table->json('event_log')->nullable();
            $table->text('last_error')->nullable();
            $table->json('provider_response')->nullable();
            $table->string('payer_phone', 32)->nullable();
            $table->timestamps();

            $table->index(['purpose', 'status']);
            $table->index('initiated_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whish_payment_intents');
    }
};
