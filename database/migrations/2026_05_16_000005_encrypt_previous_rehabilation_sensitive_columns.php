<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('previous_rehabilation', function (Blueprint $table) {
            $table->text('condition')->change();
            $table->text('clinic')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('previous_rehabilation', function (Blueprint $table) {
            $table->string('condition', 255)->change();
            $table->string('clinic', 255)->nullable()->change();
        });
    }
};
