<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The optional intake step is gone (T15). Drops the encrypted answers on booking_requests and the
 * setting on booking_settings. down() puts both columns back empty, with their old defaults: the
 * answers themselves cannot come back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn('intake');
        });

        Schema::table('booking_settings', function (Blueprint $table): void {
            $table->dropColumn('intake_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->text('intake')->nullable();
        });

        Schema::table('booking_settings', function (Blueprint $table): void {
            $table->boolean('intake_enabled')->default(true);
        });
    }
};
