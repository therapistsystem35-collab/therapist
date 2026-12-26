<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The language a patient used on the booking page (spec 7.3, 12). Every patient message for the
 * request is sent in it, long after the browser is gone. Set at submit from the public page locale
 * (tl_locale) or from the portal user's locale. Rows that exist already read as English.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->string('locale', 5)->default('en');
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn('locale');
        });
    }
};
