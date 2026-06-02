<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injury_physical_assessments', function (Blueprint $table): void {
            $columns = [
                'mobility_limitation',
                'range_of_motion',
                'strength_level',
                'balance',
                'posture',
                'notes',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('injury_physical_assessments', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('injury_physical_assessments', function (Blueprint $table): void {
            if (! Schema::hasColumn('injury_physical_assessments', 'mobility_limitation')) {
                $table->text('mobility_limitation')->nullable()->after('pain_level');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'range_of_motion')) {
                $table->text('range_of_motion')->nullable()->after('mobility_limitation');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'strength_level')) {
                $table->text('strength_level')->nullable()->after('range_of_motion');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'balance')) {
                $table->text('balance')->nullable()->after('strength_level');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'posture')) {
                $table->text('posture')->nullable()->after('balance');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'notes')) {
                $table->text('notes')->nullable()->after('posture');
            }
        });
    }
};
