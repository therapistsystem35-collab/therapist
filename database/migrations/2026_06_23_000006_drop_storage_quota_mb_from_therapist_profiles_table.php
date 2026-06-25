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
        DB::table('therapist_profiles')
            ->whereNull('max_storage')
            ->whereNotNull('storage_quota_mb')
            ->update(['max_storage' => DB::raw('storage_quota_mb')]);

        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->dropColumn('storage_quota_mb');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('storage_quota_mb')->default(5120)->after('clinic_address');
        });
    }
};
