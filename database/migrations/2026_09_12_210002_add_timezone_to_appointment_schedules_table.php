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
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->string('timezone')->nullable()->after('time');
        });

        DB::table('appointment_schedules')
            ->whereNull('timezone')
            ->orWhere('timezone', '')
            ->update(['timezone' => 'Asia/Beirut']);

        DB::statement("ALTER TABLE appointment_schedules ALTER COLUMN timezone SET DEFAULT 'Asia/Beirut'");
        DB::statement('ALTER TABLE appointment_schedules ALTER COLUMN timezone SET NOT NULL');
    }

    public function down(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropColumn('timezone');
        });
    }
};
