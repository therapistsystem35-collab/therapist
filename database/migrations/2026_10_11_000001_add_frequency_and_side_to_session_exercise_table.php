<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_exercise', function (Blueprint $table): void {
            $table->unsignedTinyInteger('times_per_day')->nullable()->after('duration_seconds');
            $table->unsignedTinyInteger('days_per_week')->nullable()->after('times_per_day');
            $table->string('side', 16)->nullable()->after('days_per_week');
        });
    }

    public function down(): void
    {
        Schema::table('session_exercise', function (Blueprint $table): void {
            $table->dropColumn(['times_per_day', 'days_per_week', 'side']);
        });
    }
};
