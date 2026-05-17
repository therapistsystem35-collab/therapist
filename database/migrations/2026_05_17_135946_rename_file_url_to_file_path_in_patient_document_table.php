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
        Schema::table('patient_document', function (Blueprint $table): void {
            $table->renameColumn('file_url', 'file_path');
        });

        DB::table('patient_document')->orderBy('id')->each(function (object $doc): void {
            $value = (string) ($doc->file_path ?? '');

            if ($value === '' || ! str_starts_with($value, 'http')) {
                return;
            }

            $parsed = parse_url($value, PHP_URL_PATH);
            $path = $parsed !== null ? ltrim($parsed, '/') : $value;

            DB::table('patient_document')
                ->where('id', $doc->id)
                ->update(['file_path' => $path]);
        });
    }

    public function down(): void
    {
        Schema::table('patient_document', function (Blueprint $table): void {
            $table->renameColumn('file_path', 'file_url');
        });
    }
};
