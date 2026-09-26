<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exercise', function (Blueprint $table): void {
            $table->unsignedInteger('source_exercise_id')
                ->nullable()
                ->after('id');

            $table->unique('source_exercise_id', 'exercise_source_exercise_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('exercise', function (Blueprint $table): void {
            $table->dropUnique('exercise_source_exercise_id_unique');
            $table->dropColumn('source_exercise_id');
        });
    }
};
