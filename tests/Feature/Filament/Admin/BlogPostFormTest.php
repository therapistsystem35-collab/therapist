<?php

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Support\BlogArticleImporter;
use App\Domains\Blog\Support\BlogPublishChecklist;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Resources\BlogPostResource\Pages\CreateBlogPost;
use App\Filament\Admin\Resources\BlogPostResource\Pages\EditBlogPost;
use App\Filament\Admin\Resources\BlogPostResource\Pages\ListBlogPosts;
use App\Filament\Admin\Resources\BlogPostResource\Schemas\BlogPostForm;
use App\Http\Controllers\PublicSite\BlogPreviewController;
use Filament\Forms\Components\MarkdownEditor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

function blogFormSummary(int $words = 45): string
{
    return implode(' ', array_fill(0, $words, 'helpful'));
}

function blogFormPost(User $admin, array $overrides = []): BlogPost
{
    static $n = 0;
    $n++;

    return BlogPost::query()->create(array_merge([
        'uuid' => (string) Str::uuid(), 'translation_group_id' => (string) Str::uuid(), 'locale' => 'en',
        'author_id' => $admin->id, 'title' => "Form post {$n}", 'slug' => "form-post-{$n}",
        'excerpt' => 'An excerpt.', 'summary' => blogFormSummary(), 'body' => 'Body text.',
        'status' => BlogPostStatus::Draft, 'robots' => 'index,follow', 'created_by' => $admin->id, 'updated_by' => $admin->id,
    ], $overrides));
}

function blogFormPayload(User $admin, BlogCategory $category, array $overrides = []): array
{
    return array_merge([
        'locale' => 'en', 'title' => 'A brand new article', 'slug' => 'a-brand-new-article',
        'excerpt' => 'A teaser.', 'summary' => blogFormSummary(), 'body' => 'Hello world.',
        'blog_category_id' => $category->id, 'author_id' => $admin->id,
    ], $overrides);
}

beforeEach(function (): void {
    config(['blog.arabic_enabled' => true]);
    config(['filesystems.blog_disk' => 'r2_public']);
    Storage::fake('r2_public');
    $this->admin = User::factory()->admin()->create();
    $this->category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $this->actingAs($this->admin);
});

it('renders one content column with only the publish card in the desktop sidebar', function (): void {
    $html = Livewire::test(CreateBlogPost::class)->html();

    expect($html)->toContain('blog-form__publish', 'blog-form__main', 'Cover image', 'More options')
        ->not->toContain('blog-form__side', '>Author<')
        ->and(strpos($html, 'blog-form__publish'))->toBeLessThan(strpos($html, 'blog-form__main'));
});

it('defaults to English and does not expose the author or raw translation uuid', function (): void {
    Livewire::test(CreateBlogPost::class)
        ->assertFormSet(['locale' => 'en'])
        ->assertFormFieldDoesNotExist('author_id')
        ->assertFormFieldExists('translation_of')
        ->assertDontSee('Translation group UUID');
});

it('has a markdown editor without file attachments and without strike through', function (): void {
    Livewire::test(CreateBlogPost::class)->assertFormFieldExists('body', function (MarkdownEditor $field): bool {
        $flat = collect($field->getToolbarButtons())->flatten()->all();

        return ! in_array('attachFiles', $flat, true) && ! in_array('strike', $flat, true)
            && collect(['bold', 'italic', 'link', 'heading', 'blockquote', 'codeBlock', 'bulletList', 'orderedList', 'table', 'undo', 'redo'])
                ->every(fn (string $button) => in_array($button, $flat, true))
            && $field->getMinHeight() === '480px';
    });
});

it('lists only untranslated posts of the other language in the translation picker', function (): void {
    $group = (string) Str::uuid();
    $lonelyAr = blogFormPost($this->admin, ['locale' => 'ar', 'title' => 'مقال وحيد']);
    $pairedAr = blogFormPost($this->admin, ['locale' => 'ar', 'title' => 'مقال مترجم', 'translation_group_id' => $group]);
    blogFormPost($this->admin, ['locale' => 'en', 'title' => 'Paired English', 'translation_group_id' => $group]);
    blogFormPost($this->admin, ['locale' => 'en', 'title' => 'Another English only']);

    $options = app(\App\Domains\Blog\Services\BlogTranslationService::class)->candidates('en')->pluck('title', 'id')->all();

    expect($options)->toBe([$lonelyAr->id => 'مقال وحيد'])
        ->and($options)->not->toHaveKey($pairedAr->id);
});

it('links the translation group when a post is created from "Create other language version"', function (): void {
    $english = blogFormPost($this->admin, ['title' => 'English original', 'slug' => 'english-original']);

    Livewire::test(EditBlogPost::class, ['record' => $english->getKey()])
        ->assertActionExists('createTranslation', fn ($action) => $action->getLabel() === 'Create Arabic version'
            && str_contains($action->getUrl(), 'translation_of='.$english->getKey()));

    Livewire::withQueryParams(['translation_of' => $english->getKey()])
        ->test(CreateBlogPost::class)
        ->assertFormSet(['locale' => 'ar', 'translation_group_id' => $english->translation_group_id, 'translation_of' => $english->getKey()])
        ->fillForm(blogFormPayload($this->admin, $this->category, ['title' => 'نسخة عربية', 'slug' => 'arabic-copy', 'locale' => 'ar']))
        ->call('saveDraft')
        ->assertHasNoFormErrors();

    $arabic = BlogPost::query()->where('slug', 'arabic-copy')->firstOrFail();
    expect($arabic->translation_group_id)->toBe($english->translation_group_id)
        ->and($arabic->locale)->toBe('ar');

    Livewire::test(EditBlogPost::class, ['record' => $english->getKey()])
        ->assertActionHidden('createTranslation');
});

it('does not copy category author or images into the pre-linked draft', function (): void {
    $english = blogFormPost($this->admin, ['blog_category_id' => $this->category->id]);

    Livewire::withQueryParams(['translation_of' => $english->getKey()])
        ->test(CreateBlogPost::class)
        ->assertFormSet(['blog_category_id' => null, 'title' => null, 'featured_alt' => null]);
});

it('generates the slug from the title until it is edited by hand and locks it after publishing', function (): void {
    $page = Livewire::test(CreateBlogPost::class)
        ->set('data.title', 'Lower Back Pain Basics')
        ->assertSet('data.slug', 'lower-back-pain-basics')
        ->set('data.slug', 'My Custom Slug')
        ->assertSet('data.slug', 'my-custom-slug')
        ->assertSet('data.slug_touched', true)
        ->set('data.title', 'Totally different title')
        ->assertSet('data.slug', 'my-custom-slug');

    expect($page)->not->toBeNull();

    $published = blogFormPost($this->admin, ['status' => BlogPostStatus::Published, 'published_at' => now()]);
    Livewire::test(EditBlogPost::class, ['record' => $published->getKey()])
        ->assertFormFieldIsReadOnly('slug')
        ->assertSee('Permanent after the post has been published.')
        ->assertFormFieldExists('slug', fn ($field) => $field->getPrefixIcon() === 'heroicon-o-lock-closed');
});

it('keeps cover alt in sync with the title until the admin edits it', function (): void {
    Livewire::test(CreateBlogPost::class)
        ->set('data.title', 'Healthy movement')
        ->assertSet('data.featured_alt', 'Healthy movement')
        ->set('data.featured_alt', 'A person stretching outdoors')
        ->assertSet('data.featured_alt_touched', true)
        ->set('data.title', 'A changed title')
        ->assertSet('data.featured_alt', 'A person stretching outdoors');
});

it('shows the full public url under the slug', function (): void {
    Livewire::test(CreateBlogPost::class)
        ->set('data.title', 'Shoulder mobility')
        ->assertSee(BlogPostForm::publicHost().'/en/blog/shoulder-mobility');
});

it('keeps publish unavailable until every checklist item is complete', function (): void {
    expect(BlogPublishChecklist::missing(['title' => 'T'], false, ''))->toBe(['body', 'category', 'featured_image'])
        ->and(BlogPublishChecklist::missing(
            ['title' => 'T', 'slug' => 's', 'excerpt' => 'e', 'summary' => blogFormSummary(45), 'body' => 'b', 'blog_category_id' => 1],
            true,
            'Alt',
        ))->toBe([])
        ->and(BlogPublishChecklist::describe(['featured_image']))->toBe('Still needed: cover image with alt text.');

    $html = Livewire::test(CreateBlogPost::class)->html();
    expect($html)->toContain('x-bind:disabled=')
        ->and($html)->toContain('Cover image with alt text', 'Before you publish');

    // Server side: publishing from the create page without an image fails and stores nothing.
    Livewire::test(CreateBlogPost::class)
        ->fillForm(blogFormPayload($this->admin, $this->category))
        ->call('publishPost');
    expect(BlogPost::query()->count())->toBe(0);
});

it('stores images uploaded on create only after the post is saved', function (): void {
    $file = UploadedFile::fake()->image('cover.jpg', 1600, 900);
    $inlineUuid = (string) Str::uuid();

    $page = Livewire::test(CreateBlogPost::class)
        ->fillForm(blogFormPayload($this->admin, $this->category, [
            'title' => '', // invalid: the save must fail before any image is stored
            'featured_image' => [$file], 'featured_alt' => 'A therapist helping a patient',
        ]))
        ->call('saveDraft');
    expect(Storage::disk('r2_public')->allFiles())->toBe([])
        ->and(BlogPost::query()->count())->toBe(0);

    $uuid = $page->get('data.uuid');
    $page->fillForm(blogFormPayload($this->admin, $this->category, [
        'featured_image' => [UploadedFile::fake()->image('cover.jpg', 1600, 900)], 'featured_alt' => 'A therapist helping a patient',
        'uuid' => $uuid,
        'inline_images' => [['uuid' => $inlineUuid, 'alt' => 'Diagram', 'file' => [UploadedFile::fake()->image('d.png', 800, 600)]]],
    ]))->call('publishPost')->assertHasNoFormErrors();

    $post = BlogPost::query()->firstOrFail();
    expect($post->uuid)->toBe($uuid)
        ->and($post->status)->toBe(BlogPostStatus::Published)
        ->and($post->images()->count())->toBe(2)
        ->and($post->images()->where('role', BlogImageRole::Inline->value)->value('uuid'))->toBe($inlineUuid)
        ->and(Storage::disk('r2_public')->allFiles())->toHaveCount(4);
});

it('auto fills alt and all empty derived fields when saving', function (): void {
    Livewire::test(CreateBlogPost::class)
        ->fillForm([
            'title' => 'Simple recovery guide',
            'body' => "# Start here\n\nThis is the first helpful sentence. This is another useful sentence for readers.",
            'blog_category_id' => $this->category->id,
            'featured_image' => [UploadedFile::fake()->image('cover.jpg', 1600, 900)], 'featured_alt' => '',
        ])
        ->call('saveDraft')
        ->assertHasNoFormErrors();

    $post = BlogPost::query()->firstOrFail();
    expect($post->slug)->toBe('simple-recovery-guide')
        ->and($post->locale)->toBe('en')
        ->and($post->excerpt)->toBe('Start here This is the first helpful sentence. This is another useful sentence for readers.')
        ->and($post->meta_title)->toBe('Simple recovery guide')
        ->and($post->meta_description)->toBe($post->excerpt)
        ->and($post->featuredImage->alt)->toBe('Simple recovery guide')
        ->and($post->author_id)->toBe($this->admin->id);
});

it('never overwrites typed derived values and keeps the author unchanged on edit', function (): void {
    $original = User::factory()->admin()->create();
    $post = blogFormPost($original, ['blog_category_id' => $this->category->id]);

    Livewire::test(EditBlogPost::class, ['record' => $post->getKey()])
        ->fillForm(['title' => 'Changed', 'slug' => 'typed-slug', 'excerpt' => 'Typed excerpt', 'meta_title' => 'Typed meta', 'meta_description' => 'Typed description'])
        ->call('saveDraft')->assertHasNoFormErrors();

    $post->refresh();
    expect($post->slug)->toBe('typed-slug')->and($post->excerpt)->toBe('Typed excerpt')
        ->and($post->meta_title)->toBe('Typed meta')->and($post->meta_description)->toBe('Typed description')
        ->and($post->author_id)->toBe($original->id);
});

it('publishes with only title body category and a cover with alt while quick answer stays optional', function (): void {
    Livewire::test(CreateBlogPost::class)->fillForm([
        'title' => 'Minimal publish', 'body' => 'A complete body.', 'blog_category_id' => $this->category->id,
        'featured_image' => [UploadedFile::fake()->image('cover.jpg', 1600, 900)], 'featured_alt' => 'A clear cover',
    ])->call('publishPost')->assertHasNoFormErrors();

    $post = BlogPost::query()->firstOrFail();
    expect($post->status)->toBe(BlogPostStatus::Published)->and($post->summary)->toBe('');
    $this->get(route('blog.show', ['locale' => 'en', 'slug' => $post->slug]))
        ->assertOk()->assertDontSee('tl-article__quick-answer', false);
});

it('imports every supported field ignores unknown keys and never saves', function (): void {
    $markdown = <<<'MD'
---
title: Imported title
category: care
slug: imported-slug
language: ar
excerpt: Imported excerpt
summary: Imported quick answer
meta_title: Imported meta title
meta_description: Imported meta description
reviewer_name: Dr Example
reviewer_credentials: MD
unknown_key: ignored
faqs:
  - { q: Question?, a: Answer. }
---
# Imported body
MD;

    Livewire::test(CreateBlogPost::class)
        ->callAction('importArticle', data: ['markdown' => $markdown])
        ->assertNotified('Article added to the form')
        ->assertFormSet([
            'title' => 'Imported title', 'blog_category_id' => $this->category->id, 'slug' => 'imported-slug',
            'locale' => 'ar', 'excerpt' => 'Imported excerpt', 'summary' => 'Imported quick answer',
            'meta_title' => 'Imported meta title', 'meta_description' => 'Imported meta description',
            'reviewer_name' => 'Dr Example', 'reviewer_credentials' => 'MD',
            'faqs' => [['question' => 'Question?', 'answer' => 'Answer.']], 'body' => '# Imported body',
        ]);

    expect(BlogPost::query()->count())->toBe(0);
});

it('rejects oversized malformed bad language and unknown category imports clearly', function (): void {
    $importer = app(BlogArticleImporter::class);
    expect(fn () => $importer->parse(str_repeat('x', BlogArticleImporter::MAX_BYTES + 1)))
        ->toThrow(InvalidArgumentException::class, 'larger than 200 KB')
        ->and(fn () => $importer->parse("---\ntitle: [broken\n---\nBody"))
        ->toThrow(InvalidArgumentException::class, 'malformed')
        ->and(fn () => $importer->parse("---\nlanguage: fr\n---\nBody"))
        ->toThrow(InvalidArgumentException::class, 'en or ar')
        ->and(fn () => $importer->parse("---\ncategory: missing\n---\nBody"))
        ->toThrow(InvalidArgumentException::class, 'Unknown category');

    expect($importer->parse("---\ncategory: Care\n---\nBody")['values']['blog_category_id'])
        ->toBe($this->category->id);
});

it('maps the hide from search toggle to noindex', function (): void {
    Livewire::test(CreateBlogPost::class)
        ->fillForm(blogFormPayload($this->admin, $this->category, ['hide_from_search' => true]))
        ->call('saveDraft')->assertHasNoFormErrors();

    expect(BlogPost::query()->firstOrFail()->robots)->toBe('noindex,follow');
});

it('allows saving a draft whose counters are outside the suggested range', function (): void {
    Livewire::test(CreateBlogPost::class)
        ->fillForm(blogFormPayload($this->admin, $this->category, ['summary' => 'Far too short.', 'excerpt' => 'Tiny.']))
        ->call('saveDraft')->assertHasNoFormErrors();

    expect(BlogPost::query()->count())->toBe(1);
});

it('lists posts with the friendly empty state and the right columns', function (): void {
    Livewire::test(ListBlogPosts::class)
        ->assertSee('No blog posts yet')
        ->assertSee('Posts appear on the public blog at /en/blog once they are published.')
        ->assertSee('Write your first post');

    $published = blogFormPost($this->admin, ['status' => BlogPostStatus::Published, 'published_at' => now()]);
    $draft = blogFormPost($this->admin);

    Livewire::test(ListBlogPosts::class)
        ->assertCanSeeTableRecords([$published, $draft])
        ->assertTableActionVisible('viewOnSite', $published)
        ->assertTableActionHidden('viewOnSite', $draft)
        ->assertTableActionVisible('preview', $draft)
        ->assertTableColumnExists('thumbnail')
        ->assertTableColumnExists('updated_at')
        ->searchTable($draft->title)
        ->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$published]);
});

it('serves the preview only to admins through an unexpired signature with noindex and no cache', function (): void {
    $draft = blogFormPost($this->admin, ['title' => 'Secret draft', 'slug' => 'secret-draft']);
    $url = BlogPreviewController::urlFor($draft);

    $this->get($url)->assertOk()->assertSee('Secret draft')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
        ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
    expect($this->get($url)->headers->get('Cache-Control'))->toContain('no-store');

    // Unsigned or tampered links are never reachable, even for an admin.
    $this->get(route('blog.preview', ['post' => $draft->uuid]))->assertForbidden();
    $this->get($url.'x')->assertForbidden();

    // Non-admins and guests with a valid signature are still refused.
    auth()->logout();
    $this->get($url)->assertRedirect();
    $this->actingAs(User::factory()->therapist()->create())->get($url)->assertForbidden();

    // Expired.
    $this->actingAs($this->admin);
    $this->travel(31)->minutes();
    $this->get($url)->assertForbidden();
});

it('opens a fresh signed preview from the admin links', function (): void {
    $draft = blogFormPost($this->admin);

    $response = $this->get(route('blog.preview.open', ['post' => $draft->uuid]));
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('signature=', 'expires=');
});
