<?php

declare(strict_types=1);

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Models\BlogSlugRedirect;
use App\Domains\Users\Models\User;
use App\Http\Controllers\PublicSite\BlogPreviewController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 2).'/Support/BlogPages.php';

/*
| The blog in French (on while locales.french_enabled is on) and the fallback: every post is listed in every blog
| language, in the reader's language when it is written in it, else in English (then Arabic, then French). A post
| shown in another language keeps the reader's URL, marks its text's language, and points its canonical at its
| own language's page; hreflang and the sitemap list only the languages a post is written in.
*/

/**
 * A published post with a cover, written in the languages given (locale => [title, slug]).
 *
 * @param  array<string, array{0: string, 1: string}>  $texts
 */
function frenchBlogPost(User $author, BlogCategory $category, array $texts, array $shared = []): BlogPost
{
    static $minutes = 0;
    $post = BlogPost::query()->create([
        'uuid' => (string) Str::uuid(), 'blog_category_id' => $category->id, 'author_id' => $author->id,
        'status' => BlogPostStatus::Published, 'published_at' => now()->subMinutes(++$minutes), 'robots' => 'index,follow',
        'created_by' => $author->id, 'updated_by' => $author->id, ...$shared,
    ]);
    foreach ($texts as $locale => [$title, $slug]) {
        $post->translations()->create([
            'locale' => $locale, 'title' => $title, 'slug' => $slug, 'excerpt' => "Excerpt {$title}", 'tldr' => '',
            'body' => "## Section\n\nText of {$title}.",
        ]);
    }
    BlogPostImage::query()->create([
        'uuid' => (string) Str::uuid(), 'blog_post_id' => $post->id, 'role' => BlogImageRole::Featured,
        'storage_prefix' => 'blog/'.$post->uuid.'/featured', 'width' => 1600, 'height' => 900, 'alt' => 'Cover', 'byte_size' => 1,
    ]);

    return $post->load('translations');
}

beforeEach(function (): void {
    Cache::flush();
    config(['locales.french_enabled' => true, 'blog.arabic_enabled' => true]);
    $this->author = User::factory()->create();
    $this->category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'name_fr' => 'Soins', 'is_active' => true]);
    $this->both = frenchBlogPost($this->author, $this->category, ['en' => ['Knee pain', 'knee-pain'], 'fr' => ['Douleur au genou', 'douleur-genou']]);
    $this->english = frenchBlogPost($this->author, $this->category, ['en' => ['Back pain', 'back-pain']]);
    $this->arabic = frenchBlogPost($this->author, $this->category, ['ar' => ['ألم الكتف', 'alam-alkatf']]);
});

it('lists every post on the French blog, in French when written in French and in its own language otherwise', function (): void {
    $this->get('/fr/blog')->assertOk();
    $props = blogRenderedProps('blog.index');

    expect(blogIndexTitles($props))->toBe(['Douleur au genou', 'Back pain', 'ألم الكتف'])
        ->and($props['featured']['lang'])->toBe('fr')
        ->and($props['featured']['url'])->toBe(route('blog.show', ['locale' => 'fr', 'slug' => 'douleur-genou']))
        ->and($props['posts'][0])->toMatchArray(['lang' => 'en', 'dir' => 'ltr', 'url' => route('blog.show', ['locale' => 'fr', 'slug' => 'back-pain'])])
        ->and($props['posts'][1])->toMatchArray(['lang' => 'ar', 'dir' => 'rtl', 'url' => route('blog.show', ['locale' => 'fr', 'slug' => 'alam-alkatf'])])
        ->and($props['posts'][0]['category'])->toBe('Soins');
});

it('serves a French post on the French blog with hreflang to its English page', function (): void {
    $this->get('/fr/blog/douleur-genou')->assertOk()->assertSee('lang="fr"', false);
    $props = blogRenderedProps('blog.article');

    expect($props['title'])->toBe('Douleur au genou')
        ->and($props['contentLocale'])->toBe('fr')
        ->and($props['head']['canonical'])->toBe(route('blog.show', ['locale' => 'fr', 'slug' => 'douleur-genou']))
        ->and($props['head']['alternates'])->toBe([
            'en' => route('blog.show', ['locale' => 'en', 'slug' => 'knee-pain']),
            'fr' => route('blog.show', ['locale' => 'fr', 'slug' => 'douleur-genou']),
            'x-default' => route('blog.show', ['locale' => 'en', 'slug' => 'knee-pain']),
        ])
        ->and($props['chrome']['links']['locales']['en'])->toBe(route('blog.show', ['locale' => 'en', 'slug' => 'knee-pain']))
        ->and($props['category']['name'])->toBe('Soins')
        ->and(collect($props['jsonLd'])->firstWhere('@type', 'BlogPosting')['inLanguage'])->toBe('fr');
});

it('shows a post with no French in English on the French blog, canonical to its English page and without hreflang', function (): void {
    $this->get('/fr/blog/back-pain')->assertOk()->assertSee('lang="fr"', false);
    $props = blogRenderedProps('blog.article');

    expect($props['title'])->toBe('Back pain')
        ->and($props['contentLocale'])->toBe('en')
        ->and($props['contentDir'])->toBe('ltr')
        ->and($props['head']['canonical'])->toBe(route('blog.show', ['locale' => 'en', 'slug' => 'back-pain']))
        ->and($props['head']['alternates'])->toBe([])
        ->and($props['breadcrumbs'][1]['url'])->toBe(route('blog.index', ['locale' => 'fr']))
        ->and($props['contactUrl'])->toBe(route('contact.show', ['locale' => 'fr']))
        // The chrome's category label is the page's language; JSON-LD names the text's language.
        ->and($props['category']['name'])->toBe('Soins')
        ->and(collect($props['jsonLd'])->firstWhere('@type', 'BlogPosting')['inLanguage'])->toBe('en');
});

it('shows an Arabic-only post in Arabic, right to left, on the English and French blogs', function (): void {
    foreach (['en', 'fr'] as $locale) {
        $this->get("/{$locale}/blog/alam-alkatf")->assertOk();
        $props = blogRenderedProps('blog.article');
        expect($props['title'])->toBe('ألم الكتف')
            ->and($props['contentLocale'])->toBe('ar')
            ->and($props['contentDir'])->toBe('rtl')
            ->and($props['head']['canonical'])->toBe(route('blog.show', ['locale' => 'ar', 'slug' => 'alam-alkatf']))
            ->and($props['head']['fonts'])->toContain(asset('fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-wght-normal.woff2'));
    }
});

it('moves another language\'s slug to the reader\'s own slug with a 301', function (): void {
    // The post is written in French: its English slug on the French blog goes to its French slug, and back.
    $this->get('/fr/blog/knee-pain')->assertStatus(301)->assertRedirect(route('blog.show', ['locale' => 'fr', 'slug' => 'douleur-genou']));
    $this->get('/en/blog/douleur-genou')->assertStatus(301)->assertRedirect(route('blog.show', ['locale' => 'en', 'slug' => 'knee-pain']));
});

it('sends an old French slug, or the slug of a removed French version, to where the post is read now', function (): void {
    BlogSlugRedirect::query()->create(['blog_post_id' => $this->both->id, 'locale' => 'fr', 'old_slug' => 'ancien-genou']);
    $this->get('/fr/blog/ancien-genou')->assertStatus(301)->assertRedirect(route('blog.show', ['locale' => 'fr', 'slug' => 'douleur-genou']));

    $this->both->translationIn('fr')->delete();
    BlogSlugRedirect::query()->create(['blog_post_id' => $this->both->id, 'locale' => 'fr', 'old_slug' => 'douleur-genou']);
    $this->get('/fr/blog/douleur-genou')->assertStatus(301)->assertRedirect(route('blog.show', ['locale' => 'fr', 'slug' => 'knee-pain']));
});

it('reads the category name and author bio in French, falling back to English', function (): void {
    $bioAuthor = BlogAuthor::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Maya', 'slug' => 'maya', 'bio_en' => 'English bio.', 'bio_fr' => 'Bio en français.']);
    $this->both->forceFill(['blog_author_id' => $bioAuthor->id])->save();
    $plain = BlogCategory::query()->create(['slug' => 'plain', 'name_en' => 'Plain', 'name_ar' => 'عادي', 'is_active' => true]);

    $this->get('/fr/blog/douleur-genou')->assertOk();
    expect(blogRenderedProps('blog.article')['author']['bio'])->toBe('Bio en français.');

    $bioAuthor->update(['bio_fr' => null]);
    $this->get('/fr/blog/douleur-genou')->assertOk();
    expect(blogRenderedProps('blog.article')['author']['bio'])->toBe('English bio.');

    expect($plain->name('fr'))->toBe('Plain')->and($this->category->name('fr'))->toBe('Soins')
        ->and($plain->description('fr'))->toBeNull();
});

it('lists one sitemap entry per written language, with hreflang between them, and no fallback pages', function (): void {
    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($sitemap)->toContain('<loc>'.url('/fr/blog/douleur-genou').'</loc>')
        ->and($sitemap)->toContain('<loc>'.url('/en/blog/knee-pain').'</loc>')
        ->and($sitemap)->toContain('hreflang="fr" href="'.url('/fr/blog/douleur-genou').'"')
        ->and($sitemap)->toContain('<loc>'.url('/ar/blog/alam-alkatf').'</loc>')
        ->and($sitemap)->not->toContain(url('/fr/blog/back-pain'))
        ->and($sitemap)->not->toContain(url('/en/blog/alam-alkatf'))
        ->and($sitemap)->toContain('<loc>'.url('/fr/blog/category/care').'</loc>');
});

it('feeds the French blog with French titles where written', function (): void {
    $feed = $this->get('/fr/blog/feed')->assertOk()->getContent();

    expect($feed)->toContain('Douleur au genou')->toContain('Back pain')->not->toContain('Knee pain')
        ->toContain(route('blog.show', ['locale' => 'fr', 'slug' => 'back-pain']));
});

it('re-renders the French blog after a translation changes', function (): void {
    $this->get('/fr/blog')->assertOk();
    $this->both->translationIn('fr')->update(['title' => 'Genou douloureux']);

    $this->get('/fr/blog')->assertOk();
    expect(blogIndexTitles(blogRenderedProps('blog.index'))[0])->toBe('Genou douloureux');
});

it('previews the language the editor picks', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(BlogPreviewController::urlFor($this->both, 'fr'))->assertOk();
    expect(blogRenderedProps('blog.article')['title'])->toBe('Douleur au genou');

    $this->get(BlogPreviewController::urlFor($this->english, 'fr'))->assertOk();
    expect(blogRenderedProps('blog.article'))->toMatchArray(['title' => 'Back pain', 'contentLocale' => 'en']);

    $this->get(route('blog.preview.open', ['post' => $this->both->uuid, 'lang' => 'fr']))->assertRedirectContains('lang=fr');
});

it('keeps the French blog off while French is off', function (): void {
    config(['locales.french_enabled' => false]);

    $this->get('/fr/blog')->assertNotFound();
    $this->get('/en/blog')->assertOk();
    // A French-only post is not shown anywhere while French is off.
    frenchBlogPost($this->author, $this->category, ['fr' => ['Seulement en français', 'seulement-fr']]);
    Cache::flush();
    $this->get('/en/blog')->assertOk();
    expect(blogIndexTitles(blogRenderedProps('blog.index')))->not->toContain('Seulement en français');
    $this->get('/en/blog/seulement-fr')->assertNotFound();
});
