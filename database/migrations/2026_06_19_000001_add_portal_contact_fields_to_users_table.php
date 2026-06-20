<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'nationality')) {
                $table->string('nationality')->nullable()->after('gender');
            }

            if (! Schema::hasColumn('users', 'blood_type')) {
                $table->string('blood_type')->nullable()->after('nationality');
            }

            if (! Schema::hasColumn('users', 'address')) {
                $table->text('address')->nullable()->after('blood_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'address')) {
                $table->dropColumn('address');
            }

            if (Schema::hasColumn('users', 'blood_type')) {
                $table->dropColumn('blood_type');
            }

            if (Schema::hasColumn('users', 'nationality')) {
                $table->dropColumn('nationality');
            }
        });
    }
};
