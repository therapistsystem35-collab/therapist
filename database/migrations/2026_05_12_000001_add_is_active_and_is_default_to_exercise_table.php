<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exercise', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('exercise', function (Blueprint $table): void {
            $table->dropColumn(['is_active', 'is_default']);
        });
    }
};
