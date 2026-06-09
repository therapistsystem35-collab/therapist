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
            if (! Schema::hasColumn('therapist_profiles', 'storage_quota_mb')) {
                $table->unsignedBigInteger('storage_quota_mb')->default(5120);
            }

            if (! Schema::hasColumn('therapist_profiles', 'storage_used_bytes')) {
                $table->unsignedBigInteger('storage_used_bytes')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            if (Schema::hasColumn('therapist_profiles', 'storage_used_bytes')) {
                $table->dropColumn('storage_used_bytes');
            }

            if (Schema::hasColumn('therapist_profiles', 'storage_quota_mb')) {
                $table->dropColumn('storage_quota_mb');
            }
        });
    }
};
