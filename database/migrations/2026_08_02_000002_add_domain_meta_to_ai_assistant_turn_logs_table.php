<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assistant_turn_logs', function (Blueprint $table): void {
            $table->string('tool_domain', 32)->nullable()->after('duration_ms');
            $table->unsignedInteger('tools_loaded')->default(0)->after('tool_domain');
            $table->unsignedInteger('llm_calls')->default(0)->after('tools_loaded');
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_turn_logs', function (Blueprint $table): void {
            $table->dropColumn(['tool_domain', 'tools_loaded', 'llm_calls']);
        });
    }
};
