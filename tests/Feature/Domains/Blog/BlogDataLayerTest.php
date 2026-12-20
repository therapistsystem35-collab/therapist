<?php

use App\Domains\Blog\Actions\DeleteBlogCategoryAction;
use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Jobs\DeleteBlogImageObjectsJob;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Models\BlogSlugRedirect;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\BlogImageService;
use App\Domains\Blog\Services\BlogPostService;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function blogTestData(User $author, array $overrides = []): BlogPostData
{
    $summary = 'This practical quick answer gives clinicians a clear overview of the topic, explains the essential decision points, highlights safe next steps, and provides enough context to act confidently while encouraging appropriate professional review whenever symptoms, risks, or individual circumstances require closer assessment and personalized care.';

    return BlogPostData::fromArray(array_merge([
        'translation_group_id' => (string) Str::uuid(), 'locale' => 'en', 'blog_category_id' => null,
        'author_id' => $author->id, 'title' => 'Safe rehabilitation guide', 'slug' => 'safe-rehabilitation-guide',
        'excerpt' => 'A concise rehabilitation guide.', 'tldr' => $summary, 'body' => '# Start safely',
        'faqs' => [['question' => 'Where should I begin?', 'answer' => 'Begin with an assessment.']],
        'reviewer_name' => null, 'reviewer_credentials' => null, 'meta_title' => null,
        'meta_description' => null, 'robots' => 'index,follow',
    ], $overrides));
}

function blogTestPost(User $admin, array $overrides = []): BlogPost
{
    if (! array_key_exists('blog_category_id', $overrides)) {
        $category = BlogCategory::query()->firstOrCreate(
            ['slug' => 'test-category'],
            ['name_en' => 'Test category', 'name_ar' => 'فئة اختبار', 'is_active' => true],
        );
        $overrides['blog_category_id'] = $category->id;
    }

    return app(BlogPostService::class)->create(blogTestData($admin, $overrides), $admin->id);
}

beforeEach(function (): void {
    config(['filesystems.blog_disk' => 'r2_public']);
});

it('creates the schema and model relationships', function (): void {
    $admin = User::factory()->admin()->create();
    $category = BlogCategory::query()->create(['slug' => 'rehab', 'name_en' => 'Rehab', 'name_ar' => 'تأهيل']);
    $post = blogTestPost($admin, ['blog_category_id' => $category->id]);
    $image = $post->images()->create([
        'uuid' => (string) Str::uuid(), 'role' => 'inline', 'storage_prefix' => "blog/{$post->uuid}/x",
        'width' => 800, 'height' => 400, 'alt' => 'Exercise example', 'byte_size' => 100,
    ]);

    expect($post->category->is($category))->toBeTrue()
        ->and($post->author->is($admin))->toBeTrue()
        ->and($post->images->first()->is($image))->toBeTrue()
        ->and($category->posts->first()->is($post))->toBeTrue();
});

it('sets publication time once and preserves it through unpublish and republish', function (): void {
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $post->images()->create(['uuid' => (string) Str::uuid(), 'role' => 'featured', 'storage_prefix' => "blog/{$post->uuid}/featured", 'width' => 800, 'height' => 400, 'alt' => 'A therapist helping a patient', 'byte_size' => 100]);

    $service = app(BlogPostService::class);
    $first = $service->publish($post, $admin->id)->published_at;
    $service->unpublish($post->refresh(), $admin->id);
    $second = $service->publish($post->refresh(), $admin->id)->published_at;

    expect($first)->not->toBeNull()->and($second?->equalTo($first))->toBeTrue();
});

it('updates content timestamp only for content edits on a published post', function (): void {
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $post->images()->create(['uuid' => (string) Str::uuid(), 'role' => 'featured', 'storage_prefix' => "blog/{$post->uuid}/featured", 'width' => 800, 'height' => 400, 'alt' => 'Featured', 'byte_size' => 100]);
    $service = app(BlogPostService::class);
    $service->publish($post, $admin->id);

    $seo = $service->update($post->refresh(), blogTestData($admin, ['translation_group_id' => $post->translation_group_id, 'slug' => $post->slug, 'meta_title' => 'SEO only']), $admin->id);
    expect($seo->content_updated_at)->toBeNull();

    $content = $service->update($seo, blogTestData($admin, ['translation_group_id' => $post->translation_group_id, 'slug' => $post->slug, 'title' => 'Changed title']), $admin->id);
    expect($content->content_updated_at)->not->toBeNull();
});

it('keeps the old slug of a published post as a redirect when the slug changes', function (): void {
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $oldSlug = $post->slug;
    $post->images()->create(['uuid' => (string) Str::uuid(), 'role' => 'featured', 'storage_prefix' => "blog/{$post->uuid}/featured", 'width' => 1, 'height' => 1, 'alt' => 'Featured', 'byte_size' => 1]);
    app(BlogPostService::class)->publish($post, $admin->id);

    $saved = app(BlogPostService::class)->update($post->refresh(), blogTestData($admin, ['translation_group_id' => $post->translation_group_id, 'slug' => 'changed']), $admin->id);

    expect($saved->slug)->toBe('changed')
        ->and(BlogSlugRedirect::query()->where('locale', 'en')->where('old_slug', $oldSlug)->value('blog_post_id'))->toBe($post->id);

    // Moving back to the old slug drops its redirect (the post lives there again) and records the other one.
    app(BlogPostService::class)->update($saved, blogTestData($admin, ['translation_group_id' => $post->translation_group_id, 'slug' => $oldSlug]), $admin->id);
    expect(BlogSlugRedirect::query()->where('old_slug', $oldSlug)->exists())->toBeFalse()
        ->and(BlogSlugRedirect::query()->where('old_slug', 'changed')->value('blog_post_id'))->toBe($post->id);
});

it('records no redirect when a draft that was never published changes its slug', function (): void {
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);

    app(BlogPostService::class)->update($post, blogTestData($admin, ['translation_group_id' => $post->translation_group_id, 'slug' => 'changed']), $admin->id);

    expect(BlogSlugRedirect::query()->count())->toBe(0);
});

it('blocks deleting a category that has posts', function (): void {
    $admin = User::factory()->admin()->create();
    $category = BlogCategory::query()->create(['slug' => 'used', 'name_en' => 'Used', 'name_ar' => 'مستخدم']);
    blogTestPost($admin, ['blog_category_id' => $category->id]);
    app(DeleteBlogCategoryAction::class)->execute($category);
})->throws(ValidationException::class, 'used by 1 post');

it('renders safe markdown and strips html unsafe links and foreign images', function (): void {
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $image = $post->images()->create(['uuid' => (string) Str::uuid(), 'role' => 'inline', 'storage_prefix' => "blog/{$post->uuid}/own", 'width' => 1, 'height' => 1, 'alt' => 'Own', 'byte_size' => 1]);
    $renderer = app(BlogContentRenderer::class);
    $own = $renderer->imageUrl($image, 'hero');
    $post->body = "<script>alert(1)</script>\n[bad](javascript:alert(1))\n![foreign](https://evil.test/x.png)\n![own]({$own})";
    $html = (string) $renderer->render($post);

    expect($html)->not->toContain('<script')->not->toContain('javascript:')->not->toContain('evil.test')->toContain($own);
});

it('requires a featured image before publishing', function (): void {
    $admin = User::factory()->admin()->create();
    app(BlogPostService::class)->publish(blogTestPost($admin), $admin->id);
})->throws(ValidationException::class, 'featured image');

it('validates real image content and produces two webp variants', function (): void {
    Storage::fake('r2_public');
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $image = app(BlogImageService::class)->upload($post, UploadedFile::fake()->image('photo.jpg', 2000, 1000), BlogImageRole::Featured, 'Therapist assisting movement');

    Storage::disk('r2_public')->assertExists($image->storage_prefix.'/hero.webp');
    Storage::disk('r2_public')->assertExists($image->storage_prefix.'/card.webp');
    expect($image->byte_size)->toBeGreaterThan(0)->and($image->alt)->not->toBeEmpty();
});

it('rejects fake image content despite an allowed extension', function (): void {
    Storage::fake('r2_public');
    $admin = User::factory()->admin()->create();
    app(BlogImageService::class)->upload(blogTestPost($admin), UploadedFile::fake()->createWithContent('fake.jpg', 'not an image'), BlogImageRole::Inline, 'Fake');
})->throws(ValidationException::class, 'real JPEG');

it('rejects oversized files and excessive pixel dimensions', function (): void {
    Storage::fake('r2_public');
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);

    expect(fn () => app(BlogImageService::class)->upload(
        $post, UploadedFile::fake()->image('large.jpg', 20, 20)->size(8193), BlogImageRole::Inline, 'Large',
    ))->toThrow(ValidationException::class, '8 MB');

    expect(fn () => app(BlogImageService::class)->upload(
        $post, UploadedFile::fake()->image('wide.jpg', 6001, 2), BlogImageRole::Inline, 'Wide',
    ))->toThrow(ValidationException::class, '6000 pixels');
});

it('rolls back newly written variants when the image row cannot be saved', function (): void {
    Storage::fake('r2_public');
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    BlogPostImage::creating(static function (): never {
        throw new \RuntimeException('database write failed');
    });

    expect(fn () => app(BlogImageService::class)->upload(
        $post, UploadedFile::fake()->image('photo.jpg', 100, 100), BlogImageRole::Inline, 'Valid alt',
    ))->toThrow(\RuntimeException::class, 'database write failed');
    expect(Storage::disk('r2_public')->allFiles())->toBeEmpty();
    BlogPostImage::flushEventListeners();
});

it('replaces a featured row and defers old object cleanup until commit', function (): void {
    Storage::fake('r2_public');
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $service = app(BlogImageService::class);
    $old = $service->upload($post, UploadedFile::fake()->image('old.jpg', 100, 100), BlogImageRole::Featured, 'Old');
    DB::beginTransaction();
    $new = $service->upload($post, UploadedFile::fake()->image('new.jpg', 100, 100), BlogImageRole::Featured, 'New');

    expect($post->images()->where('role', 'featured')->count())->toBe(1)
        ->and($post->images()->whereKey($new->id)->exists())->toBeTrue()
        ->and($post->images()->whereKey($old->id)->exists())->toBeFalse();
    Storage::disk('r2_public')->assertExists($old->storage_prefix.'/hero.webp');
    DB::rollBack();
    (new DeleteBlogImageObjectsJob([$old->storage_prefix]))->handle();
    Storage::disk('r2_public')->assertMissing($old->storage_prefix.'/hero.webp');
    Storage::disk('r2_public')->assertExists($new->storage_prefix.'/hero.webp');
});

it('deletes image rows while deferring object cleanup until commit', function (): void {
    Storage::fake('r2_public');
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $image = app(BlogImageService::class)->upload($post, UploadedFile::fake()->image('one.jpg', 100, 100), BlogImageRole::Inline, 'One');
    DB::beginTransaction();
    app(BlogImageService::class)->delete($image);

    expect(BlogPostImage::query()->whereKey($image->id)->exists())->toBeFalse();
    Storage::disk('r2_public')->assertExists($image->storage_prefix.'/hero.webp');
    DB::rollBack();
    (new DeleteBlogImageObjectsJob([$image->storage_prefix]))->handle();
    Storage::disk('r2_public')->assertMissing($image->storage_prefix.'/hero.webp');
});

it('moves a deleted post to the trash with its images, and restores it as a draft', function (): void {
    Storage::fake('r2_public');
    Queue::fake();
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $image = app(BlogImageService::class)->upload($post, UploadedFile::fake()->image('one.jpg', 100, 100), BlogImageRole::Inline, 'One');

    app(BlogPostService::class)->delete($post);

    expect(BlogPost::query()->whereKey($post->id)->exists())->toBeFalse()
        ->and(BlogPost::withTrashed()->whereKey($post->id)->exists())->toBeTrue()
        ->and(BlogPostImage::query()->whereKey($image->id)->exists())->toBeTrue();
    Storage::disk('r2_public')->assertExists($image->storage_prefix.'/hero.webp');
    Queue::assertNotPushed(DeleteBlogImageObjectsJob::class);

    $restored = app(BlogPostService::class)->restore(BlogPost::withTrashed()->findOrFail($post->id), $admin->id);
    expect($restored->trashed())->toBeFalse()->and($restored->status)->toBe(BlogPostStatus::Draft);
});

it('force-deletes a post and its image rows while deferring object cleanup until commit', function (): void {
    Storage::fake('r2_public');
    $admin = User::factory()->admin()->create();
    $post = blogTestPost($admin);
    $image = app(BlogImageService::class)->upload($post, UploadedFile::fake()->image('one.jpg', 100, 100), BlogImageRole::Inline, 'One');
    $orphanKey = 'blog/'.$post->uuid.'/orphan.webp';
    Storage::disk('r2_public')->put($orphanKey, 'orphan');
    DB::beginTransaction();
    app(BlogPostService::class)->forceDelete($post);

    expect(BlogPost::query()->whereKey($post->id)->exists())->toBeFalse()
        ->and(BlogPostImage::query()->whereKey($image->id)->exists())->toBeFalse();
    Storage::disk('r2_public')->assertExists($image->storage_prefix.'/hero.webp');
    DB::rollBack();
    (new DeleteBlogImageObjectsJob(['blog/'.$post->uuid]))->handle();
    Storage::disk('r2_public')->assertMissing($image->storage_prefix.'/hero.webp');
    Storage::disk('r2_public')->assertMissing($orphanKey);
});

it('deletes every object under only the requested prefix when the cleanup job runs', function (): void {
    Storage::fake('r2_public');
    foreach (['blog/a/one', 'blog/a/two'] as $prefix) {
        Storage::disk('r2_public')->put($prefix.'/hero.webp', 'x');
        Storage::disk('r2_public')->put($prefix.'/card.webp', 'x');
    }
    Storage::disk('r2_public')->put('blog/a/one/unexpected.bin', 'x');
    (new DeleteBlogImageObjectsJob(['blog/a/one']))->handle();
    Storage::disk('r2_public')->assertMissing('blog/a/one/hero.webp');
    Storage::disk('r2_public')->assertMissing('blog/a/one/unexpected.bin');
    Storage::disk('r2_public')->assertExists('blog/a/two/hero.webp');
});
