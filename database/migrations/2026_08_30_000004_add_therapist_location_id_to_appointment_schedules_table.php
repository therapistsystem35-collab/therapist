<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->foreignId('therapist_location_id')
                ->nullable()
                ->after('location_type')
                ->constrained('therapist_locations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('therapist_location_id');
        });
    }
};
