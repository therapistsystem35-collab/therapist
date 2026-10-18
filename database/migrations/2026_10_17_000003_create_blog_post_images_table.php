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
        Schema::create('blog_post_images', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('storage_prefix', 1024)->unique();
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('alt');
            $table->unsignedBigInteger('byte_size');
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE blog_post_images ADD CONSTRAINT blog_post_images_role_check CHECK (role IN ('featured', 'inline'))");
            DB::statement("CREATE UNIQUE INDEX blog_post_images_one_featured_per_post ON blog_post_images (blog_post_id) WHERE role = 'featured'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_images');
    }
};
