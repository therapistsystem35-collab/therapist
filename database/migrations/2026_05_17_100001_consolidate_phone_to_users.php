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
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'phone_number')) {
                $table->dropColumn('phone_number');
            }

            if (! Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 20)->nullable()->unique()->after('email');
            }
        });

        if (Schema::hasColumn('therapist_profiles', 'phone')) {
            DB::table('therapist_profiles')
                ->whereNotNull('phone')
                ->orderBy('id')
                ->each(function (object $profile): void {
                    DB::table('users')
                        ->where('id', $profile->user_id)
                        ->whereNull('phone')
                        ->update(['phone' => $profile->phone]);
                });

            Schema::table('therapist_profiles', function (Blueprint $table) {
                $table->dropColumn('phone');
            });
        }
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('therapist_profiles', 'phone')) {
                $table->string('phone', 20)->nullable();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'phone')) {
                $table->dropUnique(['phone']);
                $table->dropColumn('phone');
            }
        });
    }
};
