<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_history', function (Blueprint $table): void {
            if (! Schema::hasColumn('medical_history', 'since')) {
                $table->date('since')->nullable()->after('allergies');
            }
        });
    }

    public function down(): void
    {
        Schema::table('medical_history', function (Blueprint $table): void {
            if (Schema::hasColumn('medical_history', 'since')) {
                $table->dropColumn('since');
            }
        });
    }
};
