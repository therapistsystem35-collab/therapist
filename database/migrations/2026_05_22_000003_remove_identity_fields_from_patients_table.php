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
            $columnsToDrop = [];

            foreach (['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender'] as $column) {
                if (Schema::hasColumn('patients', $column)) {
                    $columnsToDrop[] = $column;
                }
            }

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            if (! Schema::hasColumn('patients', 'first_name')) {
                $table->string('first_name')->nullable();
            }

            if (! Schema::hasColumn('patients', 'middle_name')) {
                $table->string('middle_name')->nullable();
            }

            if (! Schema::hasColumn('patients', 'last_name')) {
                $table->string('last_name')->nullable();
            }

            if (! Schema::hasColumn('patients', 'date_of_birth')) {
                $table->date('date_of_birth')->nullable();
            }

            if (! Schema::hasColumn('patients', 'gender')) {
                $table->string('gender')->nullable();
            }
        });
    }
};
