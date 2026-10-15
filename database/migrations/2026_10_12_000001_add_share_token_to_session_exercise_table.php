<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public "Play animation" link of an assigned exercise. Null until the first
 * program PDF that includes the row is exported; existing rows stay null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_exercise', function (Blueprint $table): void {
            $table->string('share_token', 64)->nullable()->unique()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('session_exercise', function (Blueprint $table): void {
            $table->dropUnique(['share_token']);
            $table->dropColumn('share_token');
        });
    }
};
