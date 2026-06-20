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
            if (! Schema::hasColumn('patients', 'reports_access_status')) {
                $table->string('reports_access_status')->default('not_applicable');
            }
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            if (Schema::hasColumn('patients', 'reports_access_status')) {
                $table->dropColumn('reports_access_status');
            }
        });
    }
};
