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
            if (! Schema::hasColumn('injury_physical_assessments', 'impairments')) {
                $table->json('impairments')->nullable()->after('notes');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'inspection')) {
                $table->text('inspection')->nullable()->after('impairments');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'palpation')) {
                $table->text('palpation')->nullable()->after('inspection');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'rom_data')) {
                $table->json('rom_data')->nullable()->after('palpation');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'strength_data')) {
                $table->json('strength_data')->nullable()->after('rom_data');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'medications_for_problem')) {
                $table->text('medications_for_problem')->nullable()->after('strength_data');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'functional_limitations')) {
                $table->text('functional_limitations')->nullable()->after('medications_for_problem');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'sensory_motor_reflexes')) {
                $table->text('sensory_motor_reflexes')->nullable()->after('functional_limitations');
            }

            if (! Schema::hasColumn('injury_physical_assessments', 'ergo_gait')) {
                $table->text('ergo_gait')->nullable()->after('sensory_motor_reflexes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('injury_physical_assessments', function (Blueprint $table): void {
            foreach ([
                'impairments',
                'inspection',
                'palpation',
                'rom_data',
                'strength_data',
                'medications_for_problem',
                'functional_limitations',
                'sensory_motor_reflexes',
                'ergo_gait',
            ] as $column) {
                if (Schema::hasColumn('injury_physical_assessments', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
