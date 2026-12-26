<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null means "as set for the whole clinic": existing locations behave as before.
        Schema::table('booking_location_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('new_duration_min')->nullable();
            $table->unsignedSmallInteger('returning_duration_min')->nullable();
            $table->unsignedSmallInteger('min_notice_hours')->nullable();
            $table->unsignedSmallInteger('daily_cap')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_location_settings', function (Blueprint $table): void {
            $table->dropColumn(['new_duration_min', 'returning_duration_min', 'min_notice_hours', 'daily_cap']);
        });
    }
};
