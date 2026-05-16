<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->text('phone')->nullable()->change();
            $table->text('family_tel')->nullable()->change();
            $table->text('address')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->string('phone', 255)->nullable()->change();
            $table->string('family_tel', 255)->nullable()->change();
            $table->string('address', 255)->nullable()->change();
        });
    }
};
