<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surgical_history', function (Blueprint $table) {
            $table->text('surgery_name')->change();
            $table->text('hospital')->nullable()->change();
            $table->text('surgeon')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('surgical_history', function (Blueprint $table) {
            $table->string('surgery_name', 255)->change();
            $table->string('hospital', 255)->nullable()->change();
            $table->string('surgeon', 255)->nullable()->change();
        });
    }
};
