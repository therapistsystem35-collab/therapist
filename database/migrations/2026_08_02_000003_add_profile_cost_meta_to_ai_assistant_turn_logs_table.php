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
            $table->string('tool_profile', 16)->nullable()->after('tool_domain');
            $table->unsignedInteger('tool_schema_tokens')->default(0)->after('llm_calls');
            $table->unsignedInteger('tool_result_tokens')->default(0)->after('tool_schema_tokens');
            $table->string('response_strategy', 16)->nullable()->after('tool_result_tokens');
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_turn_logs', function (Blueprint $table): void {
            $table->dropColumn([
                'tool_profile',
                'tool_schema_tokens',
                'tool_result_tokens',
                'response_strategy',
            ]);
        });
    }
};
