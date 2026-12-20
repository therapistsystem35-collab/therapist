<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Blog post SEO fields:
 * - blog_author_id: the public author (blog_authors); author_id stays the admin user who wrote the post.
 * - reviewed_at: shown with the reviewer ("Reviewed by X, PT on <date>").
 * - canonical_url: overrides the canonical link when the post is republished elsewhere.
 * - primary_keyword: internal only, never rendered; keeps two posts from targeting the same search.
 * - reading_time_minutes: computed from the body on save (BlogPost::saving).
 * - deleted_at: soft deletes, so a post deleted by mistake (and its slug redirects) can be restored.
 * - summary is renamed tldr: the 2-3 sentence direct answer at the top of the post; excerpt stays the card text.
 * - an index on blog_category_id for the category pages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->foreignId('blog_author_id')->nullable()->after('author_id')->constrained('blog_authors')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewer_credentials');
            $table->string('canonical_url', 2048)->nullable()->after('robots');
            $table->string('primary_keyword', 120)->nullable()->after('canonical_url');
            $table->unsignedSmallInteger('reading_time_minutes')->default(1)->after('body');
            $table->softDeletes();
            $table->renameColumn('summary', 'tldr');
            $table->index('blog_category_id');
            $table->index('blog_author_id');
            $table->index(['locale', 'primary_keyword']);
        });

        DB::table('blog_posts')->select(['id', 'body'])->orderBy('id')->chunkById(200, function ($posts): void {
            foreach ($posts as $post) {
                $words = preg_split('/\s+/u', trim(strip_tags((string) $post->body)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                DB::table('blog_posts')->where('id', $post->id)->update([
                    'reading_time_minutes' => max(1, (int) ceil(count($words) / 200)),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->dropIndex(['locale', 'primary_keyword']);
            $table->dropIndex(['blog_author_id']);
            $table->dropIndex(['blog_category_id']);
            $table->renameColumn('tldr', 'summary');
            $table->dropSoftDeletes();
            $table->dropConstrainedForeignId('blog_author_id');
            $table->dropColumn(['reviewed_at', 'canonical_url', 'primary_keyword', 'reading_time_minutes']);
        });
    }
};
