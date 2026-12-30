<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The assessment dictionary (physios see it as "Library"): admins file assessment documents into nested categories,
 * physiotherapists browse and download them.
 *
 * Categories nest through `parent_id` (null = top level). A category that still has subcategories or files cannot be
 * deleted (restrict), and a category is never its own parent (check). Deeper cycles are refused by the save action,
 * which locks the categories while it checks.
 *
 * `file_path` is the private storage key (never a URL); `file_name` is the original name the download is saved as.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_dictionary_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('parent_id')->nullable()->constrained('assessment_dictionary_categories')->restrictOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('parent_id');
            $table->index(['parent_id', 'sort_order']);
        });

        Schema::create('assessment_dictionary_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('assessment_dictionary_categories')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('file_path', 512);
            $table->string('file_name', 255);
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('file_size');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('category_id');
            $table->index(['category_id', 'sort_order']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assessment_dictionary_categories ADD CONSTRAINT assessment_dictionary_categories_not_own_parent CHECK (parent_id IS NULL OR parent_id <> id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_dictionary_files');
        Schema::dropIfExists('assessment_dictionary_categories');
    }
};
