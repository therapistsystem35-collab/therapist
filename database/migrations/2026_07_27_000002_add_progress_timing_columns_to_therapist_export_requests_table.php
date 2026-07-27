<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_export_requests', function (Blueprint $table): void {
            $table->unsignedInteger('patients_processed')->nullable()->after('current_step');
            $table->unsignedInteger('total_patients')->nullable()->after('patients_processed');
            $table->timestamp('export_started_at')->nullable()->after('total_patients');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_export_requests', function (Blueprint $table): void {
            $table->dropColumn(['patients_processed', 'total_patients', 'export_started_at']);
        });
    }
};
