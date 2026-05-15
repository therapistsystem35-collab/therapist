<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->enum('type', ['system', 'custom'])
                ->default('custom')
                ->after('is_default');
            $table->enum('level', ['patient', 'case', 'session'])
                ->default('case')
                ->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->dropColumn(['type', 'level']);
        });
    }
};
