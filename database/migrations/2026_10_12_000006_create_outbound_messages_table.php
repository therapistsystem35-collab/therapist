<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 20)->default('whatsapp');
            $table->string('template_key', 40);
            $table->string('provider_sid', 64)->nullable()->unique();
            $table->string('status', 20);
            $table->string('error_code', 32)->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['therapist_id', 'created_at'], 'outbound_messages_therapist_created_index');
            $table->index(['template_key', 'status', 'created_at'], 'outbound_messages_template_status_created_index');
            $table->index('created_at', 'outbound_messages_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_messages');
    }
};
