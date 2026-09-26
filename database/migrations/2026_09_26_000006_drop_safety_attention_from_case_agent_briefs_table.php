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
            $table->dropColumn('safety_attention');
        });
    }

    public function down(): void
    {
        Schema::table('case_agent_briefs', function (Blueprint $table): void {
            $table->string('safety_attention', 16)->nullable();
        });
    }
};
