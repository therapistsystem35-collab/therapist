<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('therapist_profiles', 'university')) {
            return;
        }

        Schema::table('therapist_profiles', function (Blueprint $table) {
            $table->dropColumn('university');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table) {
            $table->string('university')->nullable();
        });
    }
};
