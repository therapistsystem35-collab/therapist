<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public blog authors, separate from users: the expert a post is credited to (name, photo, credentials, bio),
 * so the byline and the BlogPosting author look like a real person. `photo_path` is the storage key of the
 * WebP photo on the blog disk; `uuid` names its folder and its public media URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_authors', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 120);
            $table->string('slug', 160)->unique();
            $table->string('photo_path', 1024)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('credentials', 120)->nullable();
            $table->text('bio_en')->nullable();
            $table->text('bio_ar')->nullable();
            $table->string('linkedin_url', 2048)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_authors');
    }
};
