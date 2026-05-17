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
            $table->unsignedBigInteger('file_size')->nullable()->after('file_type');
            $table->string('formatted_file_size', 32)->nullable()->after('file_size');
        });
    }

    public function down(): void
    {
        Schema::table('patient_document', function (Blueprint $table): void {
            $table->dropColumn(['file_size', 'formatted_file_size']);
        });
    }
};
