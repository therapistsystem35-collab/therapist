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
            $table->unsignedTinyInteger('progress_percent')->nullable()->after('patient_count');
            $table->string('current_step')->nullable()->after('progress_percent');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_export_requests', function (Blueprint $table): void {
            $table->dropColumn(['progress_percent', 'current_step']);
        });
    }
};
