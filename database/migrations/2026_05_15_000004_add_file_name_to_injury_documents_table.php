<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('injury_documents', function (Blueprint $table): void {
            $table->string('file_name')->nullable()->after('file_url');
        });
    }

    public function down(): void
    {
        Schema::table('injury_documents', function (Blueprint $table): void {
            $table->dropColumn('file_name');
        });
    }
};
