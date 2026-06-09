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
            $table->renameColumn('file_url', 'file_path');
            $table->unsignedBigInteger('file_size')->nullable()->after('file_type');
            $table->string('formatted_file_size', 32)->nullable()->after('file_size');
            $table->string('file_hash', 64)->nullable()->after('formatted_file_size');
        });
    }

    public function down(): void
    {
        Schema::table('injury_documents', function (Blueprint $table): void {
            $table->dropColumn('file_hash');
            $table->dropColumn('formatted_file_size');
            $table->dropColumn('file_size');
            $table->renameColumn('file_path', 'file_url');
        });
    }
};
