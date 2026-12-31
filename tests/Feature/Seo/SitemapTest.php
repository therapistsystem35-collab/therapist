<?php

use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 2).'/Support/BlogPosts.php';

function sitemapPost(User $author, BlogCategory $category, array $attributes = []): BlogPost
{
    $slug = $attributes['slug'] ?? 'post-'.Str::random(6);

    return createBlogPost([
        'uuid' => (string) Str::uuid(), 'translation_group_id' => (string) Str::uuid(), 'locale' => 'en',
        'blog_category_id' => $category->id, 'author_id' => $author->id, 'title' => "Title {$slug}", 'slug' => $slug,
        'excerpt' => 'An excerpt.', 'tldr' => 'Summary.', 'body' => 'Body.', 'status' => BlogPostStatus::Published,
        'published_at' => now()->subMinute(), 'robots' => 'index,follow', 'created_by' => $author->id, 'updated_by' => $author->id,
        ...$attributes,
    ]);
}

beforeEach(function (): void {
    Cache::flush();
    // English and Arabic here; French has its own cases (FrenchPublicPagesTest, BlogFrenchTest).
    config(['locales.french_enabled' => false]);
    $this->author = User::factory()->create();
    $this->category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
});

it('lists the public pages in both locales with hreflang alternates and x-default', function (): void {
    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = simplexml_load_string($response->getContent());
    expect($xml)->not->toBeFalse();
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $xml->registerXPathNamespace('x', 'http://www.w3.org/1999/xhtml');
    $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));

    foreach (['home', 'about', 'policies', 'contact'] as $page) {
        expect($locs)->toContain(url("/en/{$page}"), url("/ar/{$page}"));
    }
    expect($locs)->toContain(url('/en/blog'))->not->toContain(url('/ar/blog'));

    $home = $xml->xpath('//s:url[s:loc="'.url('/en/home').'"]/x:link')[0] ?? null;
    expect($home)->not->toBeNull();
    $hreflangs = array_map(fn ($link) => (string) $link['hreflang'], $xml->xpath('//s:url[s:loc="'.url('/ar/about').'"]/x:link'));
    expect($hreflangs)->toBe(['en', 'ar', 'x-default']);
});

it('keeps non-public urls out of the sitemap', function (): void {
    $content = $this->get('/sitemap.xml')->assertOk()->getContent();
    foreach (['/login', '/admin', '/panel', '/book', '/blog-preview', '/feed', '/media/'] as $needle) {
        expect($content)->not->toContain($needle);
    }
});

it('includes published indexable posts and excludes noindex ones', function (): void {
    sitemapPost($this->author, $this->category, ['slug' => 'listed']);
    sitemapPost($this->author, $this->category, ['slug' => 'hidden-post', 'robots' => 'noindex,follow']);
    sitemapPost($this->author, $this->category, ['slug' => 'a-draft', 'status' => BlogPostStatus::Draft, 'published_at' => null]);

    $content = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($content)->toContain('/en/blog/listed', '/en/blog/category/care')
        ->not->toContain('hidden-post')->not->toContain('a-draft');
});

it('adds Arabic blog urls and hreflang only when the toggle is on', function (): void {
    $group = (string) Str::uuid();
    sitemapPost($this->author, $this->category, ['slug' => 'en-one', 'translation_group_id' => $group]);
    sitemapPost($this->author, $this->category, ['slug' => 'ar-one', 'translation_group_id' => $group, 'locale' => 'ar']);

    config(['blog.arabic_enabled' => false]);
    $off = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($off)->not->toContain('/ar/blog')->not->toMatch('#hreflang="[^"]*"[^>]*/blog#');

    Cache::flush();
    config(['blog.arabic_enabled' => true]);
    $on = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($on)->toContain('/ar/blog', '/ar/blog/ar-one', 'hreflang="x-default"');
});
