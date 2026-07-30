<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_entries', function (Blueprint $table): void {
            $table->dropUnique(['injury_id']);
        });

        Schema::table('form_entries', function (Blueprint $table): void {
            $table->timestamp('assigned_at')->nullable()->after('therapist_id');
        });

        DB::table('form_entries')->update([
            'assigned_at' => DB::raw('COALESCE(filled_at, created_at)'),
        ]);

        Schema::table('form_entries', function (Blueprint $table): void {
            $table->timestamp('assigned_at')->nullable(false)->change();
            $table->index('injury_id');
            $table->index('session_id');
            $table->index(['injury_id', 'template_id']);
            $table->index(['session_id', 'template_id']);
        });
    }

    public function down(): void
    {
        Schema::table('form_entries', function (Blueprint $table): void {
            $table->dropIndex(['injury_id', 'template_id']);
            $table->dropIndex(['session_id', 'template_id']);
            $table->dropIndex(['session_id']);
            $table->dropIndex(['injury_id']);
            $table->dropColumn('assigned_at');
            $table->unique('injury_id');
        });
    }
};
