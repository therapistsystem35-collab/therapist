<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            if (! Schema::hasColumn('patients', 'emergency_contact_name')) {
                $table->string('emergency_contact_name')->nullable()->after('family_tel');
            }

            if (! Schema::hasColumn('patients', 'emergency_contact_relation')) {
                $table->string('emergency_contact_relation')->nullable()->after('emergency_contact_name');
            }

            if (! Schema::hasColumn('patients', 'workplace')) {
                $table->string('workplace')->nullable()->after('emergency_contact_relation');
            }

            if (! Schema::hasColumn('patients', 'work_phone')) {
                $table->string('work_phone')->nullable()->after('workplace');
            }

            if (! Schema::hasColumn('patients', 'insurance_provider')) {
                $table->string('insurance_provider')->nullable()->after('work_phone');
            }

            if (! Schema::hasColumn('patients', 'insurance_holder_name')) {
                $table->string('insurance_holder_name')->nullable()->after('insurance_provider');
            }

            if (! Schema::hasColumn('patients', 'insurance_phone')) {
                $table->string('insurance_phone')->nullable()->after('insurance_holder_name');
            }

            if (! Schema::hasColumn('patients', 'pmh')) {
                $table->text('pmh')->nullable()->after('insurance_phone');
            }

            if (! Schema::hasColumn('patients', 'family_history')) {
                $table->text('family_history')->nullable()->after('pmh');
            }

            if (! Schema::hasColumn('patients', 'general_health_status')) {
                $table->text('general_health_status')->nullable()->after('family_history');
            }

            if (! Schema::hasColumn('patients', 'activities_personal')) {
                $table->text('activities_personal')->nullable()->after('general_health_status');
            }

            if (! Schema::hasColumn('patients', 'activities_work')) {
                $table->text('activities_work')->nullable()->after('activities_personal');
            }

            if (! Schema::hasColumn('patients', 'activities_devices')) {
                $table->text('activities_devices')->nullable()->after('activities_work');
            }
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $columns = [
                'emergency_contact_name',
                'emergency_contact_relation',
                'workplace',
                'work_phone',
                'insurance_provider',
                'insurance_holder_name',
                'insurance_phone',
                'pmh',
                'family_history',
                'general_health_status',
                'activities_personal',
                'activities_work',
                'activities_devices',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('patients', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
