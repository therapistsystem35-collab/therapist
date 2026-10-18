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
        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('translation_group_id')->index();
            $table->string('locale', 2);
            $table->foreignId('blog_category_id')->nullable()->constrained('blog_categories')->nullOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->string('slug', 200);
            $table->text('excerpt');
            $table->text('summary');
            $table->longText('body');
            $table->jsonb('faqs')->nullable();
            $table->string('reviewer_name')->nullable();
            $table->string('reviewer_credentials')->nullable();
            $table->string('status')->default('draft')->index();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('content_updated_at')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('robots', 50)->default('index,follow');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['locale', 'slug']);
            $table->unique(['translation_group_id', 'locale']);
            $table->index(['locale', 'status', 'published_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE blog_posts ADD CONSTRAINT blog_posts_locale_check CHECK (locale IN ('en', 'ar'))");
            DB::statement("ALTER TABLE blog_posts ADD CONSTRAINT blog_posts_status_check CHECK (status IN ('draft', 'published'))");
            DB::statement("ALTER TABLE blog_posts ADD CONSTRAINT blog_posts_published_at_check CHECK (status <> 'published' OR published_at IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
    }
};
