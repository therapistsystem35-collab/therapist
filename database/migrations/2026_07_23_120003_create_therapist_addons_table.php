<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapist_addons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('addon_catalog_id')->constrained('addon_catalog')->restrictOnDelete();
            $table->string('status', 32)->default('active');
            $table->boolean('auto_renew')->default(true);
            $table->timestamp('started_at');
            $table->timestamp('current_period_ends_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expiry_popup_acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['therapist_id', 'addon_catalog_id']);
            $table->index(['status', 'current_period_ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_addons');
    }
};
