<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injury_pain_points', function (Blueprint $table) {
            $table->dropColumn('view');
        });
    }

    public function down(): void
    {
        Schema::table('injury_pain_points', function (Blueprint $table) {
            $table->enum('view', ['front', 'back'])->after('injury_id');
        });
    }
};
