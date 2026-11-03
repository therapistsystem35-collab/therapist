<?php

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 2).'/Support/BlogPages.php';

function seoBlogPost(User $author, BlogCategory $category, array $overrides = []): BlogPost
{
    $locale = $overrides['locale'] ?? 'en';
    $uuid = (string) Str::uuid();
    $post = BlogPost::query()->create(array_merge([
        'uuid' => $uuid, 'translation_group_id' => (string) Str::uuid(), 'locale' => $locale,
        'blog_category_id' => $category->id, 'author_id' => $author->id,
        'title' => 'SEO post '.$uuid, 'slug' => 'seo-post-'.$uuid,
        'excerpt' => 'Published excerpt only.', 'summary' => implode(' ', array_fill(0, 45, 'answer')),
        'body' => '## Safe body\n\nSecret full body text.', 'faqs' => null,
        'status' => BlogPostStatus::Published, 'published_at' => now()->subDay(),
        'robots' => 'index,follow', 'created_by' => $author->id, 'updated_by' => $author->id,
    ], $overrides));
    $imageUuid = (string) Str::uuid();
    BlogPostImage::query()->create([
        'uuid' => $imageUuid, 'blog_post_id' => $post->id, 'role' => BlogImageRole::Featured,
        'storage_prefix' => "blog/{$post->uuid}/{$imageUuid}", 'width' => 1600, 'height' => 900,
        'alt' => 'Accessible image', 'byte_size' => 9,
    ]);

    return $post->refresh()->load('featuredImage');
}

beforeEach(function (): void {
    config(['blog.arabic_enabled' => true]);
    config(['filesystems.blog_disk' => 'r2', 'app.url' => 'https://theralink.test']);
    Storage::fake('r2');
    Cache::flush();
});

it('serves published media with immutable headers and returns 304 for its etag', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $post = seoBlogPost($author, $category);
    $key = $post->featuredImage->storage_prefix.'/hero.webp';
    Storage::disk('r2')->put($key, 'webp-data');
    $url = route('blog.media', ['postUuid' => $post->uuid, 'imageUuid' => $post->featuredImage->uuid, 'variant' => 'hero']);

    $response = $this->get($url)->assertOk()
        ->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))
        ->toContain('public', 'max-age=31536000', 'immutable');
    expect($response->streamedContent())->toBe('webp-data');
    $this->withHeader('If-None-Match', $response->headers->get('ETag'))->get($url)->assertStatus(304);
});

it('does not expose unknown draft malformed or non-blog object keys while admins can preview drafts', function (): void {
    $author = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $draft = seoBlogPost($author, $category, ['status' => BlogPostStatus::Draft, 'published_at' => null]);
    Storage::disk('r2')->put($draft->featuredImage->storage_prefix.'/card.webp', 'draft');
    $url = route('blog.media', ['postUuid' => $draft->uuid, 'imageUuid' => $draft->featuredImage->uuid, 'variant' => 'card']);

    $this->get($url)->assertNotFound();
    $this->actingAs($admin)->get($url)->assertOk();
    $this->get('/media/blog/not-a-uuid/'.$draft->featuredImage->uuid.'/card.webp')->assertNotFound();
    $this->get('/media/blog/'.$draft->uuid.'/'.$draft->featuredImage->uuid.'/original.webp')->assertNotFound();
    $this->get('/media/blog/'.Str::uuid().'/'.Str::uuid().'/hero.webp')->assertNotFound();

    $draft->featuredImage->forceFill(['storage_prefix' => 'patients/123/private-document.webp'])->save();
    Storage::disk('r2')->put('patients/123/private-document.webp/hero.webp', 'private');
    $this->actingAs($admin)->get($url)->assertNotFound();
});

it('renders valid required article and collection json ld and omits faq schema without faqs', function (): void {
    $author = User::factory()->create(['first_name' => 'Maya', 'last_name' => 'Haddad']);
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $post = seoBlogPost($author, $category, ['content_updated_at' => now(), 'faqs' => [['question' => 'Why?', 'answer' => 'Because.']]]);

    $this->get('/en/blog/'.$post->slug)->assertOk();
    $schemas = collect(blogRenderedProps('blog.article')['jsonLd']);
    $posting = $schemas->firstWhere('@type', 'BlogPosting');
    expect($posting)->toMatchArray([
        'headline' => $post->title, 'inLanguage' => 'en', 'articleSection' => 'Care',
    ])->and($posting['image'])->toMatchArray(['width' => 1600, 'height' => 900])
        ->and($posting['publisher']['@id'])->toBe('https://theralink.test/#organization')
        ->and($posting['publisher']['sameAs'])->toContain('https://www.instagram.com/theralink.lb')
        ->and($schemas->pluck('@type')->all())->toBe(['BlogPosting', 'BreadcrumbList', 'FAQPage']);

    $post->update(['faqs' => null]);
    $this->get('/en/blog/'.$post->slug)->assertOk();
    expect(collect(blogRenderedProps('blog.article')['jsonLd'])->pluck('@type')->all())->toBe(['BlogPosting', 'BreadcrumbList']);

    $this->get('/en/blog')->assertOk();
    $collection = blogRenderedProps('blog.index')['jsonLd'][0];
    expect($collection['@type'])->toBe('CollectionPage')
        ->and($collection['mainEntity']['@type'])->toBe('ItemList')
        ->and($collection['mainEntity']['numberOfItems'])->toBe(1);
});

it('builds locale-scoped sitemap rss and llms documents from published content only', function (): void {
    $author = User::factory()->create();
    $active = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $inactive = BlogCategory::query()->create(['slug' => 'hidden', 'name_en' => 'Hidden', 'name_ar' => 'مخفي', 'is_active' => false]);
    $group = (string) Str::uuid();
    $english = seoBlogPost($author, $active, ['translation_group_id' => $group, 'title' => 'Published English', 'slug' => 'published-en']);
    $arabic = seoBlogPost($author, $active, ['translation_group_id' => $group, 'locale' => 'ar', 'title' => 'منشور عربي', 'slug' => 'published-ar']);
    $draft = seoBlogPost($author, $inactive, ['title' => 'Draft secret', 'slug' => 'draft-secret', 'status' => BlogPostStatus::Draft, 'published_at' => null]);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
    expect(simplexml_load_string($sitemap))->not->toBeFalse();
    expect($sitemap)->toContain('https://theralink.test/en/home', '/en/blog/published-en', '/ar/blog/published-ar', '/en/blog/category/care')
        ->not->toContain($draft->slug)->not->toContain('/blog/category/hidden')
        ->toContain('lastmod')->toContain('hreflang="ar"');

    $feed = $this->get('/en/blog/feed')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')->getContent();
    expect(simplexml_load_string($feed))->not->toBeFalse();
    expect($feed)->toContain($english->title, $english->excerpt)->not->toContain($arabic->title, $draft->title, 'Secret full body text');

    $llms = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();
    expect($llms)->toContain($english->title, $arabic->title, '/en/home')->not->toContain($draft->title);
});

it('invalidates every seo cache document whenever blog content is saved or deleted', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $post = seoBlogPost($author, $category);
    $keys = ['blog:sitemap', 'blog:llms', 'blog:feed:en', 'blog:feed:ar'];
    foreach ($keys as $key) {
        Cache::put($key, 'stale');
    }
    $post->update(['title' => 'Updated']);
    foreach ($keys as $key) {
        expect(Cache::has($key))->toBeFalse();
    }

    foreach ($keys as $key) {
        Cache::put($key, 'stale');
    }
    $post->delete();
    foreach ($keys as $key) {
        expect(Cache::has($key))->toBeFalse();
    }
});

it('keeps the existing organization schema partial byte-identical', function (): void {
    expect(hash_file('sha256', resource_path('views/public/partials/organization-json-ld.blade.php')))
        ->toBe('585e76922d45d6c7c65c66706d65438f58b6a27df2fc26d71523a8c0094df027');
});

it('keeps robots rules open for blog feeds media and llms while retaining the sitemap line', function (): void {
    $robots = file_get_contents(public_path('robots.txt'));
    expect($robots)->toContain('Sitemap: https://theralink.cloud/sitemap.xml')
        ->not->toContain('Disallow: /blog')
        ->not->toContain('Disallow: /media/blog')
        ->not->toContain('Disallow: /llms.txt');
});
