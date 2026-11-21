<?php

use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

it('serves every sitemap url with 200', function (bool $arabic): void {
    Cache::flush();
    config(['blog.arabic_enabled' => $arabic]);
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $group = (string) Str::uuid();
    foreach ([['en', 'one-en'], ['ar', 'one-ar']] as [$locale, $slug]) {
        BlogPost::query()->create([
            'uuid' => (string) Str::uuid(), 'translation_group_id' => $group, 'locale' => $locale,
            'blog_category_id' => $category->id, 'author_id' => $author->id, 'title' => "Title {$slug}", 'slug' => $slug,
            'excerpt' => 'An excerpt.', 'summary' => 'Summary.', 'body' => 'Body.', 'status' => BlogPostStatus::Published,
            'published_at' => now()->subMinute(), 'robots' => 'index,follow', 'created_by' => $author->id, 'updated_by' => $author->id,
        ]);
    }

    $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));
    expect($locs)->not->toBeEmpty();

    foreach ($locs as $loc) {
        $path = parse_url($loc, PHP_URL_PATH);
        $this->get($path)->assertOk();
    }
})->with([[false], [true]]);
