<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->string('reminder_mode')->default('relative')->after('reminder_display_name');
            $table->time('reminder_time')->nullable()->after('reminder_mode');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->dropColumn(['reminder_mode', 'reminder_time']);
        });
    }
};
