<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_document', function (Blueprint $table): void {
            $table->string('file_hash', 64)->nullable()->after('formatted_file_size');
        });
    }

    public function down(): void
    {
        Schema::table('patient_document', function (Blueprint $table): void {
            $table->dropColumn('file_hash');
        });
    }
};
