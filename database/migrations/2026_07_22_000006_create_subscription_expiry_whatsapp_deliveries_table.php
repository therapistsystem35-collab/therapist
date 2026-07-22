<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_expiry_whatsapp_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_profile_id')
                ->constrained('therapist_profiles')
                ->cascadeOnDelete();
            $table->timestamp('captured_subscription_ends_at');
            $table->string('status', 20)->default('queued');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['therapist_profile_id', 'captured_subscription_ends_at'],
                'sub_expiry_wa_profile_expiry_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_expiry_whatsapp_deliveries');
    }
};
