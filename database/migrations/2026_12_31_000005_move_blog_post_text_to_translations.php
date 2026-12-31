<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A blog post becomes one post with a translation per language (en, ar, fr), instead of one post per language.
 *
 * - blog_post_translations holds the text a reader sees in one language: title, slug, excerpt, TL;DR, body, FAQs,
 *   meta title and description, primary keyword and the reading time computed from the body.
 * - blog_posts keeps what every language shares: category, authors, reviewer, cover and pictures, status, dates,
 *   robots and canonical URL.
 * - Every existing post keeps its text as the one translation in its own language. Posts were never linked to one
 *   another in the admin (translation_group_id was set per post), so no two posts are merged.
 * - Categories get name_fr and description_fr, authors bio_fr; empty French reads the English text.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TEXT_COLUMNS = ['title', 'slug', 'excerpt', 'tldr', 'body', 'faqs', 'meta_title', 'meta_description', 'primary_keyword', 'reading_time_minutes'];

    public function up(): void
    {
        Schema::create('blog_post_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->string('locale', 2);
            $table->string('title');
            $table->string('slug', 200);
            $table->text('excerpt');
            $table->text('tldr');
            $table->longText('body');
            $table->jsonb('faqs')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('primary_keyword', 120)->nullable();
            $table->unsignedSmallInteger('reading_time_minutes')->default(1);
            $table->timestamps();

            $table->unique(['blog_post_id', 'locale']);
            $table->unique(['locale', 'slug']);
            $table->index(['locale', 'primary_keyword']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE blog_post_translations ADD CONSTRAINT blog_post_translations_locale_check CHECK (locale IN ('en', 'ar', 'fr'))");
        }

        DB::statement(
            'INSERT INTO blog_post_translations (blog_post_id, locale, title, slug, excerpt, tldr, body, faqs, meta_title, meta_description, primary_keyword, reading_time_minutes, created_at, updated_at) '
            .'SELECT id, locale, title, slug, excerpt, tldr, body, faqs, meta_title, meta_description, primary_keyword, reading_time_minutes, created_at, updated_at FROM blog_posts'
        );

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE blog_posts DROP CONSTRAINT IF EXISTS blog_posts_locale_check');
        }

        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->dropUnique(['locale', 'slug']);
            $table->dropUnique(['translation_group_id', 'locale']);
            $table->dropIndex(['locale', 'status', 'published_at']);
            $table->dropIndex(['locale', 'primary_keyword']);
            $table->dropIndex(['translation_group_id']);
        });

        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->dropColumn(['translation_group_id', 'locale', ...self::TEXT_COLUMNS]);
            $table->index(['status', 'published_at']);
        });

        Schema::table('blog_slug_redirects', function (Blueprint $table): void {
            // An old slug now belongs to one language of a post; the post id still finds the post.
            $table->index('blog_post_id');
        });

        Schema::table('blog_categories', function (Blueprint $table): void {
            $table->string('name_fr', 120)->nullable()->after('name_ar');
            $table->text('description_fr')->nullable()->after('description_ar');
        });

        Schema::table('blog_authors', function (Blueprint $table): void {
            $table->text('bio_fr')->nullable()->after('bio_ar');
        });
    }

    /** Back to one row per language: each post keeps its English text (else its first translation); other languages are lost. */
    public function down(): void
    {
        Schema::table('blog_authors', function (Blueprint $table): void {
            $table->dropColumn('bio_fr');
        });
        Schema::table('blog_categories', function (Blueprint $table): void {
            $table->dropColumn(['name_fr', 'description_fr']);
        });
        Schema::table('blog_slug_redirects', function (Blueprint $table): void {
            $table->dropIndex(['blog_post_id']);
        });

        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->dropIndex(['status', 'published_at']);
            $table->uuid('translation_group_id')->nullable();
            $table->string('locale', 2)->nullable();
            $table->string('title')->nullable();
            $table->string('slug', 200)->nullable();
            $table->text('excerpt')->nullable();
            $table->text('tldr')->nullable();
            $table->longText('body')->nullable();
            $table->jsonb('faqs')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('primary_keyword', 120)->nullable();
            $table->unsignedSmallInteger('reading_time_minutes')->default(1);
        });

        $posts = DB::table('blog_posts')->pluck('id');
        foreach ($posts as $postId) {
            $translation = DB::table('blog_post_translations')->where('blog_post_id', $postId)
                ->orderByRaw("CASE locale WHEN 'en' THEN 0 WHEN 'ar' THEN 1 ELSE 2 END")->first();
            $values = $translation !== null
                ? collect((array) $translation)->only(self::TEXT_COLUMNS)->all() + ['locale' => $translation->locale === 'fr' ? 'en' : $translation->locale]
                : ['locale' => 'en', 'title' => '', 'slug' => 'post-'.$postId, 'excerpt' => '', 'tldr' => '', 'body' => ''];
            DB::table('blog_posts')->where('id', $postId)->update([...$values, 'translation_group_id' => (string) Str::uuid()]);
        }

        Schema::dropIfExists('blog_post_translations');

        Schema::table('blog_posts', function (Blueprint $table): void {
            $table->index('translation_group_id');
            $table->unique(['locale', 'slug']);
            $table->unique(['translation_group_id', 'locale']);
            $table->index(['locale', 'status', 'published_at']);
            $table->index(['locale', 'primary_keyword']);
        });
    }
};
