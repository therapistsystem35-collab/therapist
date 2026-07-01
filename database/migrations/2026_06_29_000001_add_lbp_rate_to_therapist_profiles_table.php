<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->decimal('lbp_rate', 15, 2)->unsigned()->default(90000)->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->dropColumn('lbp_rate');
        });
    }
};
