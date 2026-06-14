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
            if (Schema::hasColumn('injury_physical_assessments', 'impairments')) {
                $table->dropColumn('impairments');
            }
        });
    }

    public function down(): void
    {
        Schema::table('injury_physical_assessments', function (Blueprint $table): void {
            if (! Schema::hasColumn('injury_physical_assessments', 'impairments')) {
                $table->json('impairments')->nullable()->after('notes');
            }
        });
    }
};
