<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('patients', 'dob') && ! Schema::hasColumn('patients', 'date_of_birth')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->renameColumn('dob', 'date_of_birth');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('patients', 'date_of_birth') && ! Schema::hasColumn('patients', 'dob')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->renameColumn('date_of_birth', 'dob');
            });
        }
    }
};
