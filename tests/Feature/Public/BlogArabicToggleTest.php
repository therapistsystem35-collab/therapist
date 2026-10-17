<?php

use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Support\BlogArticleImporter;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Resources\BlogCategoryResource\Pages\CreateBlogCategory;
use App\Filament\Admin\Resources\BlogPostResource\Pages\CreateBlogPost;
use App\Filament\Admin\Resources\BlogPostResource\Pages\EditBlogPost;
use App\Filament\Admin\Resources\BlogPostResource\Pages\ListBlogPosts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;

function toggleBlogPost(User $author, BlogCategory $category, string $locale, string $slug, ?string $group = null): BlogPost
{
    return BlogPost::query()->create([
        'uuid' => (string) Str::uuid(), 'translation_group_id' => $group ?? (string) Str::uuid(), 'locale' => $locale,
        'blog_category_id' => $category->id, 'author_id' => $author->id, 'title' => "Title {$slug}", 'slug' => $slug,
        'excerpt' => 'An excerpt.', 'summary' => 'Summary.', 'body' => 'Body.', 'status' => BlogPostStatus::Published,
        'published_at' => now()->subMinute(), 'robots' => 'index,follow', 'created_by' => $author->id, 'updated_by' => $author->id,
    ]);
}

beforeEach(function (): void {
    Cache::flush();
    $this->author = User::factory()->create();
    $this->category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $group = (string) Str::uuid();
    $this->en = toggleBlogPost($this->author, $this->category, 'en', 'english-article', $group);
    $this->ar = toggleBlogPost($this->author, $this->category, 'ar', 'english-article-ar', $group);
    $this->arOnly = toggleBlogPost($this->author, $this->category, 'ar', 'arabic-only');
});

describe('arabic disabled', function (): void {
    beforeEach(fn () => config(['blog.arabic_enabled' => false]));

    it('defaults to disabled', function (): void {
        expect(config('blog.arabic_enabled'))->toBeFalse();
        expect((bool) (include base_path('config/blog.php'))['arabic_enabled'])->toBeFalse();
    });

    it('redirects Arabic blog URLs with a 302 to the English equivalent', function (): void {
        $this->get('/ar/blog')->assertStatus(302)->assertRedirect('/en/blog');
        $this->get('/ar/blog/feed')->assertStatus(302)->assertRedirect('/en/blog/feed');
        $this->get('/ar/blog/category/care')->assertStatus(302)->assertRedirect('/en/blog/category/care');
        $this->get('/ar/blog/category/missing')->assertStatus(302)->assertRedirect('/en/blog');
        $this->get('/ar/blog/english-article')->assertStatus(302)->assertRedirect('/en/blog/english-article');
        $this->get('/ar/blog/arabic-only')->assertStatus(302)->assertRedirect('/en/blog');
        $this->get('/ar/blog/unknown')->assertStatus(302)->assertRedirect('/en/blog');
    });

    it('does not set the Arabic locale cookie when redirecting', function (): void {
        $this->get('/ar/blog')->assertCookieMissing('tl_locale');
    });

    it('hides the Blog link from the Arabic nav and footer but not the English ones', function (): void {
        $this->get('/ar/home')->assertOk()->assertDontSee('/ar/blog', false);
        $this->get('/ar/about')->assertOk()->assertDontSee('/ar/blog', false);
        $this->get('/en/home')->assertOk()->assertSee('/en/blog', false);
    });

    it('keeps Arabic blog URLs out of the sitemap and llms.txt', function (): void {
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        expect($sitemap)->not->toContain('/ar/blog')->and($sitemap)->toContain('/en/blog/english-article')
            ->and($sitemap)->toContain('/en/blog/category/care')
            ->and($sitemap)->not->toMatch('#hreflang="[^"]*"[^>]*/blog#')
            ->and($sitemap)->toContain('/ar/home');

        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        expect($llms)->not->toContain('/ar/blog')->and($llms)->toContain('/en/blog/english-article')
            ->and($llms)->toContain('/en/blog');
    });

    it('renders no hreflang on blog pages and sends the switcher to the Arabic home page', function (): void {
        foreach (['/en/blog', '/en/blog/category/care', '/en/blog/english-article'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            expect($html)->not->toContain('rel="alternate" hreflang')
                ->and($html)->not->toContain('/ar/blog')
                ->and($html)->toContain('/ar/home');
        }
    });

    it('hides the language controls on the post form and the Create Arabic version action', function (): void {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateBlogPost::class)
            ->assertFormFieldHidden('locale')
            ->assertFormFieldHidden('translation_of');
        Livewire::test(EditBlogPost::class, ['record' => $this->en->getKey()])
            ->assertActionHidden('createTranslation');
        Livewire::test(ListBlogPosts::class)->assertTableFilterHidden('locale');
    });

    it('always creates new posts in English even if a language is submitted', function (): void {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(CreateBlogPost::class)
            ->fillForm([
                'title' => 'Fresh article', 'slug' => 'fresh-article', 'excerpt' => 'x', 'summary' => 'x', 'body' => 'Hello.',
                'blog_category_id' => $this->category->id, 'locale' => 'ar',
            ])
            ->call('saveDraft')->assertHasNoFormErrors();

        expect(BlogPost::query()->where('slug', 'fresh-article')->value('locale'))->toBe('en');
    });

    it('keeps the language of an existing Arabic post when it is edited', function (): void {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(EditBlogPost::class, ['record' => $this->arOnly->getKey()])
            ->fillForm(['excerpt' => 'Edited excerpt'])
            ->call('saveDraft')->assertHasNoFormErrors();

        expect($this->arOnly->refresh()->locale)->toBe('ar')->and($this->arOnly->excerpt)->toBe('Edited excerpt');
    });

    it('ignores the language key when importing', function (): void {
        $result = (new BlogArticleImporter)->parse("---\ntitle: Imported\nlanguage: ar\n---\nBody");
        expect($result['values'])->not->toHaveKey('locale')->and($result['values']['title'])->toBe('Imported');

        $bad = (new BlogArticleImporter)->parse("---\ntitle: Imported\nlanguage: fr\n---\nBody");
        expect($bad['values'])->not->toHaveKey('locale');
    });

    it('makes Name (Arabic) optional on the category form and still saves', function (): void {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateBlogCategory::class)
            ->assertSee('Name (Arabic)')
            ->fillForm(['name_en' => 'Only English'])
            ->call('create')->assertHasNoFormErrors();

        $category = BlogCategory::query()->where('name_en', 'Only English')->firstOrFail();
        expect($category->name_ar)->not->toBeNull();
    });
});

describe('arabic enabled', function (): void {
    beforeEach(fn () => config(['blog.arabic_enabled' => true]));

    it('serves Arabic blog pages instead of redirecting', function (): void {
        $this->get('/ar/blog')->assertOk()->assertSee($this->arOnly->title);
        $this->get('/ar/blog/feed')->assertOk();
        $this->get('/ar/blog/category/care')->assertOk();
        $this->get('/ar/blog/arabic-only')->assertOk();
    });

    it('shows the Blog link in the Arabic nav and footer', function (): void {
        $this->get('/ar/home')->assertOk()->assertSee('/ar/blog', false);
    });

    it('includes Arabic blog URLs and hreflang in the sitemap and llms.txt', function (): void {
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        expect($sitemap)->toContain('/ar/blog/english-article-ar')->and($sitemap)->toContain('hreflang="ar"');

        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        expect($llms)->toContain('/ar/blog')->and($llms)->toContain('/ar/blog/arabic-only');
    });

    it('renders hreflang and links the switcher to the translation', function (): void {
        $html = $this->get('/en/blog/english-article')->assertOk()->getContent();
        expect($html)->toContain('rel="alternate" hreflang="ar"')->and($html)->toContain('/ar/blog/english-article-ar');

        $index = $this->get('/en/blog')->assertOk()->getContent();
        expect($index)->toContain('rel="alternate" hreflang="ar"');
    });

    it('shows the language controls and Create Arabic version action', function (): void {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateBlogPost::class)->assertFormFieldVisible('locale')->assertFormFieldVisible('translation_of');
        Livewire::test(EditBlogPost::class, ['record' => $this->arOnly->getKey()])->assertActionVisible('createTranslation');
        Livewire::test(ListBlogPosts::class)->assertTableFilterVisible('locale');
    });

    it('imports the language key', function (): void {
        $result = (new BlogArticleImporter)->parse("---\ntitle: Imported\nlanguage: ar\n---\nBody");
        expect($result['values']['locale'])->toBe('ar');
    });

    it('requires Name (Arabic) on the category form', function (): void {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateBlogCategory::class)
            ->fillForm(['name_en' => 'Needs Arabic'])
            ->call('create')->assertHasFormErrors(['name_ar' => 'required']);
    });
});
