<?php

use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Models\BlogSlugRedirect;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 2).'/Support/BlogPages.php';

/*
| The blog SEO fields on the public pages: slug redirects, scheduling, soft deletes, the public author,
| the review date, the canonical override, hand-picked related posts, captions and category meta.
*/

function seoFieldsPost(User $writer, BlogCategory $category, array $overrides = []): BlogPost
{
    static $sequence = 0;
    $sequence++;
    $title = $overrides['title'] ?? "SEO article {$sequence}";

    $post = BlogPost::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'translation_group_id' => (string) Str::uuid(),
        'locale' => 'en',
        'blog_category_id' => $category->id,
        'author_id' => $writer->id,
        'title' => $title,
        'slug' => Str::slug($title).'-'.$sequence,
        'excerpt' => 'A practical excerpt.',
        'tldr' => 'The direct answer.',
        'body' => "## Section\n\n".implode(' ', array_fill(0, 450, 'word')),
        'status' => BlogPostStatus::Published,
        'published_at' => now()->subMinutes($sequence),
        'robots' => 'index,follow',
        'created_by' => $writer->id,
        'updated_by' => $writer->id,
    ], $overrides));

    BlogPostImage::query()->create([
        'uuid' => (string) Str::uuid(), 'blog_post_id' => $post->id, 'role' => BlogImageRole::Featured,
        'storage_prefix' => 'blog/'.$post->uuid.'/featured', 'width' => 1600, 'height' => 1000,
        'alt' => 'A clinician', 'caption' => 'Week one of the plan.', 'byte_size' => 100,
    ]);

    return $post;
}

function seoFieldsCategory(): BlogCategory
{
    return BlogCategory::query()->firstOrCreate(['slug' => 'knee'], ['name_en' => 'Knee', 'name_ar' => 'الركبة', 'is_active' => true]);
}

beforeEach(function (): void {
    Cache::flush();
});

it('answers 301 from an old slug to the post, and 404 once the post is in the trash', function (): void {
    $post = seoFieldsPost(User::factory()->create(), seoFieldsCategory(), ['slug' => 'new-slug']);
    BlogSlugRedirect::query()->create(['blog_post_id' => $post->id, 'locale' => 'en', 'old_slug' => 'old-slug']);

    $this->get('/en/blog/old-slug')->assertStatus(301)->assertRedirect(route('blog.show', ['locale' => 'en', 'slug' => 'new-slug']));
    $this->get('/en/blog/never-existed')->assertNotFound();

    $post->delete();
    $this->get('/en/blog/old-slug')->assertNotFound();
    $this->get('/en/blog/new-slug')->assertNotFound();

    $post->restore();
    $this->get('/en/blog/new-slug')->assertOk();
});

it('hides a post published with a future date until then', function (): void {
    $post = seoFieldsPost(User::factory()->create(), seoFieldsCategory(), ['published_at' => now()->addDay()]);

    $this->get('/en/blog/'.$post->slug)->assertNotFound();
    $this->get('/sitemap.xml')->assertOk()->assertDontSee($post->slug);

    $this->travel(2)->days();
    Cache::flush();
    $this->get('/en/blog/'.$post->slug)->assertOk();
});

it('credits the public author with credentials, the review date, the cover caption and the canonical override', function (): void {
    $author = BlogAuthor::query()->create([
        'uuid' => (string) Str::uuid(), 'name' => 'Maya Haddad', 'slug' => 'maya-haddad', 'job_title' => 'Physiotherapist',
        'credentials' => 'PT, DPT', 'bio_en' => 'Ten years with runners.', 'linkedin_url' => 'https://www.linkedin.com/in/maya', 'is_active' => true,
    ]);
    $post = seoFieldsPost(User::factory()->create(), seoFieldsCategory(), [
        'blog_author_id' => $author->id,
        'reviewer_name' => 'Karim Saad', 'reviewer_credentials' => 'PT', 'reviewed_at' => '2026-11-02',
        'canonical_url' => 'https://www.linkedin.com/pulse/original',
    ]);

    $this->get('/en/blog/'.$post->slug)->assertOk();
    $props = blogRenderedProps('blog.article');
    $posting = collect($props['jsonLd'])->firstWhere('@type', 'BlogPosting');

    expect($props['byline']['author'])->toBe('Maya Haddad, PT, DPT')
        ->and($props['byline']['reviewer'])->toBe('Karim Saad, PT')
        ->and($props['byline']['reviewedOn']['iso'])->toStartWith('2026-11-02')
        ->and($props['author'])->toMatchArray(['name' => 'Maya Haddad, PT, DPT', 'jobTitle' => 'Physiotherapist', 'bio' => 'Ten years with runners.'])
        ->and($props['coverCaption'])->toBe('Week one of the plan.')
        ->and($props['tldr'])->toBe('The direct answer.')
        ->and($props['head']['canonical'])->toBe('https://www.linkedin.com/pulse/original')
        ->and($posting['author'])->toMatchArray(['@type' => 'Person', 'name' => 'Maya Haddad', 'jobTitle' => 'Physiotherapist', 'honorificSuffix' => 'PT, DPT', 'sameAs' => ['https://www.linkedin.com/in/maya']])
        ->and($posting['mainEntityOfPage'])->toMatchArray(['reviewedBy' => ['@type' => 'Person', 'name' => 'Karim Saad'], 'lastReviewed' => '2026-11-02'])
        ->and(json_encode($props))->not->toContain('primary_keyword');
});

it('shows hand-picked related posts first, then fills from the category', function (): void {
    $writer = User::factory()->create();
    $category = seoFieldsCategory();
    $other = BlogCategory::query()->create(['slug' => 'back', 'name_en' => 'Back', 'name_ar' => 'الظهر', 'is_active' => true]);
    $post = seoFieldsPost($writer, $category);
    $sameCategory = seoFieldsPost($writer, $category, ['title' => 'Same category']);
    $pickedA = seoFieldsPost($writer, $other, ['title' => 'Picked A']);
    $pickedB = seoFieldsPost($writer, $other, ['title' => 'Picked B']);
    $draft = seoFieldsPost($writer, $other, ['title' => 'Draft pick', 'status' => BlogPostStatus::Draft, 'published_at' => null]);
    $post->relatedPosts()->sync([$pickedB->id => ['sort_order' => 0], $draft->id => ['sort_order' => 1], $pickedA->id => ['sort_order' => 2]]);

    $this->get('/en/blog/'.$post->slug)->assertOk();

    expect(collect(blogRenderedProps('blog.article')['related'])->pluck('title')->all())
        ->toBe(['Picked B', 'Picked A', 'Same category']);
});

it('stores the reading time on save and shows it on cards', function (): void {
    $post = seoFieldsPost(User::factory()->create(), seoFieldsCategory());

    expect($post->refresh()->reading_time_minutes)->toBe(3);

    $post->update(['body' => 'Short now.']);
    expect($post->refresh()->reading_time_minutes)->toBe(1);

    $this->get('/en/blog')->assertOk();
    expect(blogRenderedProps('blog.index')['featured']['minutes'])->toBe(1);
});

it('uses the category meta title and description on the English category page', function (): void {
    seoFieldsCategory()->update(['meta_title' => 'Knee pain guides', 'meta_description' => 'Practical knee rehab articles.']);
    seoFieldsPost(User::factory()->create(), seoFieldsCategory());

    $this->get('/en/blog/category/knee')->assertOk();
    $head = blogRenderedProps('blog.index')['head'];

    expect($head['title'])->toBe('Knee pain guides')->and($head['description'])->toBe('Practical knee rehab articles.');
});

it('keeps only well-formed FAQs as {question, answer}', function (): void {
    expect(BlogPostData::faqs([
        ['question' => ' Why? ', 'answer' => ' Because. ', 'extra' => 'dropped'],
        ['question' => 'No answer'],
        'not an item',
    ]))->toBe([['question' => 'Why?', 'answer' => 'Because.']])
        ->and(BlogPostData::faqs([]))->toBeNull();
});
