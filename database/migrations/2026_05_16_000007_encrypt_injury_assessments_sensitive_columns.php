<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injury_physical_assessments', function (Blueprint $table) {
            $table->text('strength_level')->nullable()->change();
            $table->text('balance')->nullable()->change();
            $table->text('posture')->nullable()->change();
        });

        Schema::table('injury_psychological', function (Blueprint $table) {
            $table->text('compliance_level')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('injury_physical_assessments', function (Blueprint $table) {
            $table->string('strength_level', 255)->nullable()->change();
            $table->string('balance', 255)->nullable()->change();
            $table->string('posture', 255)->nullable()->change();
        });

        Schema::table('injury_psychological', function (Blueprint $table) {
            $table->string('compliance_level', 255)->nullable()->change();
        });
    }
};
