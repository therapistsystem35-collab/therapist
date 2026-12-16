<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Old slugs of a post: /{locale}/blog/{old_slug} answers 301 to the post's current URL instead of 404,
 * so a slug change keeps its rankings. One old slug per locale points at one post.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_slug_redirects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->string('locale', 2);
            $table->string('old_slug', 200);
            $table->timestamps();

            $table->unique(['locale', 'old_slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_slug_redirects');
    }
};
