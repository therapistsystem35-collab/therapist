<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injuries', function (Blueprint $table) {
            $table->text('diagnose')->nullable()->change();
            $table->text('cause')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('injuries', function (Blueprint $table) {
            $table->string('diagnose', 255)->nullable()->change();
            $table->string('cause', 255)->nullable()->change();
        });
    }
};
