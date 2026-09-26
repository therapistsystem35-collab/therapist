<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_agent_briefs', function (Blueprint $table): void {
            $table->dropUnique(['injury_id']);
            $table->index(['injury_id', 'therapist_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('case_agent_briefs', function (Blueprint $table): void {
            $table->dropIndex(['injury_id', 'therapist_id', 'status']);
            $table->unique('injury_id');
        });
    }
};
