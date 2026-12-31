<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The single-column `parent_id` and `category_id` indexes of the assessment dictionary repeat the first column of
 * the `(parent_id, sort_order)` and `(category_id, sort_order)` indexes, which serve every lookup by parent or
 * category (and the foreign keys) on their own. Dropping them saves a write per row and changes no query.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_dictionary_categories', function (Blueprint $table): void {
            $table->dropIndex(['parent_id']);
        });

        Schema::table('assessment_dictionary_files', function (Blueprint $table): void {
            $table->dropIndex(['category_id']);
        });
    }

    public function down(): void
    {
        Schema::table('assessment_dictionary_categories', function (Blueprint $table): void {
            $table->index('parent_id');
        });

        Schema::table('assessment_dictionary_files', function (Blueprint $table): void {
            $table->index('category_id');
        });
    }
};
