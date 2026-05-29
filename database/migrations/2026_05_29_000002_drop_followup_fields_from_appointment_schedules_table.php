<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table) {
            $table->dropColumn(['needs_followup', 'followup_note']);
        });
    }

    public function down(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table) {
            $table->boolean('needs_followup')->default(false)->after('notes');
            $table->string('followup_note', 500)->nullable()->after('needs_followup');
        });
    }
};
