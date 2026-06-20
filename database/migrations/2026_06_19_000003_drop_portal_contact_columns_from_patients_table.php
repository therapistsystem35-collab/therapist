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
            if (Schema::hasColumn('patients', 'nationality')) {
                $table->dropColumn('nationality');
            }

            if (Schema::hasColumn('patients', 'blood_type')) {
                $table->dropColumn('blood_type');
            }

            if (Schema::hasColumn('patients', 'address')) {
                $table->dropColumn('address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            if (! Schema::hasColumn('patients', 'nationality')) {
                $table->string('nationality')->nullable();
            }

            if (! Schema::hasColumn('patients', 'blood_type')) {
                $table->string('blood_type')->nullable();
            }

            if (! Schema::hasColumn('patients', 'address')) {
                $table->text('address')->nullable();
            }
        });
    }
};
