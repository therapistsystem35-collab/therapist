<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - caption on blog_post_images (shown under the picture; alt stays the accessible description).
 * - meta_title and meta_description on blog_categories, since category pages can rank too.
 * - blog_post_related: related posts chosen by hand, in order, for internal linking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_post_images', function (Blueprint $table): void {
            $table->string('caption', 255)->nullable()->after('alt');
        });

        Schema::table('blog_categories', function (Blueprint $table): void {
            $table->string('meta_title', 60)->nullable()->after('description_ar');
            $table->string('meta_description', 320)->nullable()->after('meta_title');
        });

        Schema::create('blog_post_related', function (Blueprint $table): void {
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->foreignId('related_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->primary(['blog_post_id', 'related_post_id']);
            $table->index('related_post_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE blog_post_related ADD CONSTRAINT blog_post_related_not_self_check CHECK (blog_post_id <> related_post_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_related');

        Schema::table('blog_categories', function (Blueprint $table): void {
            $table->dropColumn(['meta_title', 'meta_description']);
        });

        Schema::table('blog_post_images', function (Blueprint $table): void {
            $table->dropColumn('caption');
        });
    }
};
