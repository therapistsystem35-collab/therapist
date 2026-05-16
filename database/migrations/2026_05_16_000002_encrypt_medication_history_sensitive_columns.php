<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medication_history', function (Blueprint $table) {
            $table->text('medicationm_name')->change();
            $table->text('dosage')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('medication_history', function (Blueprint $table) {
            $table->string('medicationm_name', 255)->change();
            $table->string('dosage', 255)->nullable()->change();
        });
    }
};
