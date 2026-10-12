<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_daily_activity', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('activity_date');
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->unsignedInteger('hits')->default(1);

            $table->unique(['user_id', 'activity_date'], 'user_daily_activity_user_date_unique');
            $table->index('activity_date', 'user_daily_activity_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_daily_activity');
    }
};
