<?php

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\BlogImageService;
use App\Domains\Blog\Services\BlogPostService;
use App\Domains\Users\Models\User;
use Database\Seeders\BlogDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 3).'/Support/BlogPosts.php';

beforeEach(function (): void {
    Storage::fake('local');
});

afterEach(function (): void {
    app()->detectEnvironment(fn (): string => 'testing');
});

function useLocalBlogDemoEnvironment(): void
{
    app()->detectEnvironment(fn (): string => 'local');
    config(['filesystems.blog_disk' => 'local']);
}

it('refuses to seed outside local before writing anything', function (): void {
    User::factory()->admin()->create();

    expect(fn () => app(BlogDemoSeeder::class)->run(
        app(BlogPostService::class),
        app(BlogImageService::class),
        app(BlogContentRenderer::class),
    ))->toThrow(RuntimeException::class, 'local-only');

    expect(BlogPost::query()->count())->toBe(0)->and(BlogCategory::query()->count())->toBe(0);
});

it('refuses an r2 blog disk before writing anything', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    config(['filesystems.blog_disk' => 'r2']);
    User::factory()->admin()->create();

    expect(fn () => $this->seed(BlogDemoSeeder::class))
        ->toThrow(RuntimeException::class, 'requires a local blog image disk');

    expect(BlogPost::query()->count())->toBe(0)->and(BlogCategory::query()->count())->toBe(0);

    $this->artisan('blog:demo-clear')
        ->assertFailed()
        ->expectsOutputToContain('requires a local blog image disk');
});

it('creates an idempotent preview dataset and clears only demo records and files', function (): void {
    useLocalBlogDemoEnvironment();
    $admin = User::factory()->admin()->create();

    $this->seed(BlogDemoSeeder::class);

    $demo = BlogPost::query()->with('translations')->whereHas('translations', fn ($text) => $text->where('slug', 'like', 'demo-%'))->get();
    expect($demo)->toHaveCount(15)
        ->and($demo->where('status', BlogPostStatus::Draft))->toHaveCount(2)
        ->and($demo->where('status', BlogPostStatus::Published))->toHaveCount(13)
        ->and($demo->where('robots', 'noindex,follow'))->toHaveCount(1)
        ->and(BlogCategory::query()->whereIn('slug', array_keys(BlogDemoSeeder::categoryDefinitions()))->count())->toBe(6)
        ->and($demo->every(fn (BlogPost $post): bool => $post->featuredImage()->exists()))->toBeTrue();

    $long = $demo->filter(fn (BlogPost $post): bool => str_starts_with($post->slug, 'demo-reducing-')
        || str_starts_with($post->slug, 'demo-clinical-documentation-')
        || str_starts_with($post->slug, 'demo-building-home-'));
    expect($long)->toHaveCount(3)
        ->and($long->every(fn (BlogPost $post): bool => str_word_count(strip_tags(Str::markdown($post->body))) >= 1500
            && substr_count($post->body, '## ') >= 5))->toBeTrue()
        ->and($demo->filter(fn (BlogPost $post): bool => filled($post->tldr) && count($post->faqs ?? []) >= 3))->count()->toBeGreaterThanOrEqual(4)
        ->and($demo->firstWhere('slug', 'demo-explaining-progress-with-visual-examples')->images()->where('role', BlogImageRole::Inline->value)->count())->toBe(2);

    $firstDates = $demo->mapWithKeys(fn (BlogPost $post): array => [$post->slug => $post->published_at?->toISOString()])->all();
    $files = Storage::disk('local')->allFiles('blog');
    $this->seed(BlogDemoSeeder::class);

    expect(BlogPost::query()->with('translations')->whereHas('translations', fn ($text) => $text->where('slug', 'like', 'demo-%'))->count())->toBe(15)
        ->and(Storage::disk('local')->allFiles('blog'))->toBe($files)
        ->and(BlogPost::query()->with('translations')->whereHas('translations', fn ($text) => $text->where('slug', 'like', 'demo-%'))->get()->mapWithKeys(
            fn (BlogPost $post): array => [$post->slug => $post->published_at?->toISOString()],
        )->all())->toBe($firstDates);

    $category = BlogCategory::query()->where('slug', 'practice-management')->firstOrFail();
    $real = createBlogPost([
        'uuid' => (string) Str::uuid(), 'translation_group_id' => (string) Str::uuid(), 'locale' => 'en',
        'blog_category_id' => $category->id, 'author_id' => $admin->id, 'title' => 'A real local post',
        'slug' => 'real-local-post', 'excerpt' => 'Real excerpt', 'tldr' => '', 'body' => 'Real body',
        'status' => BlogPostStatus::Draft, 'robots' => 'index,follow', 'created_by' => $admin->id, 'updated_by' => $admin->id,
    ]);
    app(BlogImageService::class)->upload(
        $real,
        UploadedFile::fake()->image('real.jpg', 1600, 900),
        BlogImageRole::Featured,
        'A real image',
    );
    $realFiles = Storage::disk('local')->allFiles('blog/'.$real->uuid);

    $this->artisan('blog:demo-clear')->assertSuccessful()->expectsOutputToContain('Blog demo cleared: 15 post(s)');

    expect(BlogPost::query()->with('translations')->whereHas('translations', fn ($text) => $text->where('slug', 'like', 'demo-%'))->count())->toBe(0)
        ->and(BlogPost::query()->whereKey($real->id)->exists())->toBeTrue()
        ->and(BlogCategory::query()->whereKey($category->id)->exists())->toBeTrue()
        ->and(BlogCategory::query()->where('description_en', BlogDemoSeeder::CATEGORY_MARKER)->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('blog/'.$real->uuid))->toBe($realFiles)
        ->and(collect(Storage::disk('local')->allFiles('blog'))->reject(fn (string $path): bool => str_contains($path, $real->uuid))->values()->all())->toBe([]);
});
