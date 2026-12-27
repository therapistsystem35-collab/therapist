<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_activity_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('activity_date');
            $table->unsignedSmallInteger('hour');
            $table->unsignedInteger('hits')->default(1);

            $table->unique(['user_id', 'activity_date', 'hour'], 'user_activity_hours_user_date_hour_unique');
            $table->index(['activity_date', 'hour'], 'user_activity_hours_date_hour_index');
        });

        DB::statement('ALTER TABLE user_activity_hours ADD CONSTRAINT user_activity_hours_hour_range CHECK (hour BETWEEN 0 AND 23)');
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activity_hours');
    }
};
