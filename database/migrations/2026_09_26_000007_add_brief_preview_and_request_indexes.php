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
        Schema::table('case_agent_briefs', function (Blueprint $table): void {
            $table->boolean('has_request_context')->default(false)->after('request_context');
            $table->string('preview', 96)->nullable()->after('has_request_context');
        });

        DB::table('case_agent_briefs')
            ->whereNotNull('request_context')
            ->update(['has_request_context' => true]);

        Schema::table('case_agent_brief_requests', function (Blueprint $table): void {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('case_agent_brief_requests', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
        });

        Schema::table('case_agent_briefs', function (Blueprint $table): void {
            $table->dropColumn(['has_request_context', 'preview']);
        });
    }
};
