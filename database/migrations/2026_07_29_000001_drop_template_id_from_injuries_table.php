<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injuries', function (Blueprint $table): void {
            $table->dropForeign(['template_id']);
            $table->dropIndex(['template_id', 'status']);
            $table->dropColumn('template_id');
        });
    }

    public function down(): void
    {
        Schema::table('injuries', function (Blueprint $table): void {
            $table->foreignId('template_id')->nullable()->constrained('templates')->nullOnDelete();
            $table->index(['template_id', 'status']);
        });
    }
};
