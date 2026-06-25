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
            $table->unsignedInteger('max_patients')->nullable()->after('subscription_ends_at');
            $table->unsignedInteger('max_storage')->nullable()->after('max_patients');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->dropColumn(['max_patients', 'max_storage']);
        });
    }
};
