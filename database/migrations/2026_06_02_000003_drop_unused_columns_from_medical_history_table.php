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
            $columns = ['family_history', 'smoking_status', 'alchohol_use'];

            foreach ($columns as $column) {
                if (Schema::hasColumn('medical_history', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('medical_history', function (Blueprint $table): void {
            $after = Schema::hasColumn('medical_history', 'since') ? 'since' : 'allergies';

            if (! Schema::hasColumn('medical_history', 'family_history')) {
                $table->text('family_history')->nullable()->after($after);
                $after = 'family_history';
            }

            if (! Schema::hasColumn('medical_history', 'smoking_status')) {
                $table->string('smoking_status')->nullable()->after($after);
                $after = 'smoking_status';
            }

            if (! Schema::hasColumn('medical_history', 'alchohol_use')) {
                $table->text('alchohol_use')->nullable()->after($after);
            }
        });
    }
};
