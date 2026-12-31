<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogPostService;
use Database\Seeders\BlogDemoSeeder;
use Illuminate\Console\Command;

final class BlogDemoClearCommand extends Command
{
    protected $signature = 'blog:demo-clear';

    protected $description = 'Delete local blog demo posts, their images, and unused demo categories';

    public function handle(BlogPostService $blogPosts): int
    {
        if (! app()->environment('local')) {
            $this->error('blog:demo-clear is local-only. APP_ENV must be local; nothing was deleted.');

            return self::FAILURE;
        }

        $disk = (string) config('filesystems.blog_disk');
        $driver = (string) config("filesystems.disks.{$disk}.driver");
        if ($disk === 'r2' || $driver !== 'local') {
            $this->error("blog:demo-clear requires a local blog image disk; '{$disk}' uses '{$driver}'. Nothing was deleted.");

            return self::FAILURE;
        }

        $posts = BlogPost::query()->withTrashed()->with('translations')
            ->whereHas('translations', fn ($text) => $text->where('locale', 'en')->where('slug', 'like', 'demo-%'))
            ->orderBy('id')->get();
        foreach ($posts as $post) {
            $slug = $post->localize('en')->slug;
            $blogPosts->forceDelete($post);
            $this->line("Deleted post: {$slug}");
        }

        $deletedCategories = 0;
        foreach (array_keys(BlogDemoSeeder::categoryDefinitions()) as $slug) {
            $category = BlogCategory::query()->where('slug', $slug)->first();
            if ($category === null || $category->description_en !== BlogDemoSeeder::CATEGORY_MARKER || $category->posts()->exists()) {
                continue;
            }
            $category->delete();
            $deletedCategories++;
            $this->line("Deleted unused category: {$slug}");
        }

        $this->info(sprintf('Blog demo cleared: %d post(s), %d unused category/categories.', $posts->count(), $deletedCategories));

        return self::SUCCESS;
    }
}
