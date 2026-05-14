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
            $table->string('family_tel')->nullable()->after('phone');
            $table->string('father_name')->nullable()->after('mother_name');
            $table->date('referred_date')->nullable()->after('reffered_by');
            $table->text('diagnosis')->nullable()->after('referred_date');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn([
                'family_tel',
                'father_name',
                'diagnosis',
                'referred_date',
            ]);
        });
    }
};
