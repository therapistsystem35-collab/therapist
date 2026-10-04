<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the request's phone passed OTP (spec 7.4, decision 1). Only a verified pending request holds
 * capacity and counts toward the daily cap. OTP is off by default, so new rows are unverified. Rows that
 * exist already read as unverified too, so they stop holding: that is the v1.6 rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->boolean('phone_verified')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn('phone_verified');
        });
    }
};
