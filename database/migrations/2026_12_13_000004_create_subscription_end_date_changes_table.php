<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_end_date_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('old_ends_at')->nullable();
            $table->timestamp('new_ends_at')->nullable();
            $table->string('reason', 40);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('whish_payment_intent_id')->nullable();
            $table->timestamp('created_at');

            $table->index(['therapist_user_id', 'id']);
            // One Whish payment moves the end date once.
            $table->unique('whish_payment_intent_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_end_date_changes');
    }
};
