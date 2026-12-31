<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

const BLOG_POST_OPTIONS_JSON = ['arabic_enabled', 'blog_locales', 'categories' => ['*' => ['id', 'name', 'slug']], 'authors', 'related_posts', 'checklist' => ['*' => ['key', 'label']], 'host', 'limits' => ['excerpt' => ['min', 'max'], 'tldr' => ['min', 'max'], 'alt' => ['max'], 'caption' => ['max'], 'related' => ['max'], 'meta_title' => ['max'], 'meta_description' => ['max', 'max_length']], 'media_template'];

const BLOG_POST_TEXT_JSON = ['title', 'slug', 'excerpt', 'tldr', 'body', 'faqs', 'meta_title', 'meta_description', 'primary_keyword', 'slug_redirects', 'view_url'];

function blogPostsTestCategory(): BlogCategory
{
    return BlogCategory::query()->create([
        'slug' => 'care',
        'name_en' => 'Care',
        'name_ar' => 'Care',
        'is_active' => true,
    ]);
}

it('saves a draft and rejects publish without a cover image', function (): void {
    $admin = User::factory()->admin()->create();
    $categoryId = EncryptedId::encode((int) blogPostsTestCategory()->id);

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts', [
            'intent' => 'draft',
            'data' => [
                'translations' => ['en' => ['title' => 'Shoulder stretches', 'body' => 'Hold each stretch for twenty seconds.']],
                'blog_category_id' => $categoryId,
            ],
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    $postId = (int) EncryptedId::decode((string) $created->json('data.id'));
    $post = BlogPost::query()->findOrFail($postId);
    expect($post->slug)->toBe('shoulder-stretches')
        ->and($post->title)->toBe('Shoulder stretches')
        ->and($post->status)->toBe(BlogPostStatus::Draft);

    $before = BlogPost::query()->count();

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts', [
            'intent' => 'publish',
            'data' => [
                'translations' => ['en' => ['title' => 'Needs a cover', 'body' => 'The body is ready.']],
                'blog_category_id' => $categoryId,
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['data.featured_image']);

    expect(BlogPost::query()->count())->toBe($before);

    $this->actingAs($admin)
        ->getJson('/api/admin/blog-posts?search=Shoulder')
        ->assertOk()
        ->assertJsonStructure([
            'data' => ['*' => ['id', 'title', 'languages', 'category', 'status', 'published_at', 'updated_at', 'updated_exact', 'thumbnail', 'view_url', 'preview_url']],
            'meta' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
            'blog_url',
            'options' => BLOG_POST_OPTIONS_JSON,
        ])
        ->assertJsonPath('data.0.title', 'Shoulder stretches')
        ->assertJsonPath('data.0.languages', ['EN'])
        ->assertJsonPath('data.0.category', 'Care')
        ->assertJsonPath('data.0.status', 'Draft')
        ->assertJsonPath('meta.per_page', 10);
});

it('shows, updates, unpublishes and deletes a post', function (): void {
    Storage::fake('r2');
    $admin = User::factory()->admin()->create();
    $category = blogPostsTestCategory();
    $categoryId = EncryptedId::encode((int) $category->id);

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts', [
            'intent' => 'draft',
            'data' => ['translations' => ['en' => ['title' => 'Knee care', 'body' => 'Bend slowly.']], 'blog_category_id' => $categoryId],
        ])
        ->assertCreated();
    $id = rawurlencode((string) $created->json('data.id'));

    $shown = $this->actingAs($admin)
        ->getJson('/api/admin/blog-posts/'.$id)
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'id', 'uuid', 'blog_category_id', 'languages',
                'translations' => ['en' => BLOG_POST_TEXT_JSON, 'ar' => BLOG_POST_TEXT_JSON, 'fr' => BLOG_POST_TEXT_JSON],
                'blog_author_id', 'reviewer_name', 'reviewer_credentials', 'reviewed_at', 'canonical_url',
                'related_post_ids', 'trashed',
                'hide_from_search', 'status', 'published_at', 'content_updated_at', 'featured_existing', 'featured_alt', 'featured_caption',
                'featured_url', 'inline_images', 'preview_url',
            ],
            'options' => BLOG_POST_OPTIONS_JSON,
        ])
        ->assertJsonPath('data.translations.en.title', 'Knee care')
        ->assertJsonPath('data.translations.fr.title', '')
        ->assertJsonPath('data.languages', ['en']);

    expect(EncryptedId::decode((string) $shown->json('data.blog_category_id')))->toBe((int) $category->id)
        // the same string as the option, so the form can show it as selected
        ->and(collect($shown->json('options.categories'))->pluck('id')->all())->toContain($shown->json('data.blog_category_id'));

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/'.$id, [
            'intent' => 'save',
            'data' => ['translations' => ['en' => ['title' => 'Knee recovery', 'body' => 'Bend slowly.']], 'blog_category_id' => $categoryId, 'hide_from_search' => true],
        ])
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    $post = BlogPost::query()->findOrFail(EncryptedId::decode((string) $created->json('data.id')));
    expect($post->title)->toBe('Knee recovery')
        ->and($post->robots)->toBe('noindex,follow');

    $post->forceFill(['status' => BlogPostStatus::Published, 'published_at' => now()])->save();

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/'.$id.'/unpublish')
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    expect($post->refresh()->status)->toBe(BlogPostStatus::Draft);

    $this->actingAs($admin)
        ->deleteJson('/api/admin/blog-posts/'.$id)
        ->assertOk()
        ->assertExactJson(['data' => ['deleted' => true]]);

    expect(BlogPost::query()->find($post->id))->toBeNull();
    Storage::disk((string) config('filesystems.blog_disk'))->assertMissing('blog/'.$post->uuid);
});

it('rejects an invalid post with data.* field names', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts', ['intent' => 'draft', 'data' => ['translations' => ['en' => ['slug' => 'not a slug!']]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['data.blog_category_id', 'data.translations.en.slug']);

    $categoryId = EncryptedId::encode((int) blogPostsTestCategory()->id);
    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts', ['intent' => 'draft', 'data' => ['blog_category_id' => $categoryId]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['data.translations']);

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts', ['intent' => 'draft', 'data' => ['blog_category_id' => $categoryId, 'translations' => ['en' => ['title' => '', 'body' => ''], 'de' => ['title' => 'x']]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['data.translations']);

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts', ['intent' => 'draft', 'data' => ['blog_category_id' => $categoryId, 'translations' => ['fr' => ['title' => 'Genou', 'body' => '']]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['data.translations.fr.body']);

    $this->actingAs($admin)
        ->getJson('/api/admin/blog-posts?status=archived')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
});

it('writes a post in English and French, lists and filters it by language, and drops a cleared language', function (): void {
    $admin = User::factory()->admin()->create();
    $categoryId = EncryptedId::encode((int) blogPostsTestCategory()->id);

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts', [
            'intent' => 'draft',
            'data' => [
                'blog_category_id' => $categoryId,
                'translations' => [
                    'en' => ['title' => 'Knee care', 'body' => 'Bend slowly.', 'faqs' => [['question' => 'How long?', 'answer' => 'Six weeks.']]],
                    'ar' => ['title' => '', 'body' => ''],
                    'fr' => ['title' => 'Soins du genou', 'body' => 'Pliez doucement.', 'meta_description' => 'Un guide pour le genou.'],
                ],
            ],
        ])
        ->assertCreated();
    $id = rawurlencode((string) $created->json('data.id'));
    $post = BlogPost::query()->with('translations')->findOrFail(EncryptedId::decode((string) $created->json('data.id')));

    expect($post->languages())->toBe(['en', 'fr'])
        ->and($post->localize('fr')->slug)->toBe('soins-du-genou')
        ->and($post->meta_description)->toBe('Un guide pour le genou.')
        ->and($post->localize('en')->faqs)->toEqual([['question' => 'How long?', 'answer' => 'Six weeks.']]);

    $this->actingAs($admin)->getJson('/api/admin/blog-posts/'.$id)
        ->assertOk()
        ->assertJsonPath('data.languages', ['en', 'fr'])
        ->assertJsonPath('data.translations.fr.title', 'Soins du genou')
        ->assertJsonPath('data.translations.fr.slug', 'soins-du-genou')
        ->assertJsonPath('data.translations.ar.title', '');

    $this->actingAs($admin)->getJson('/api/admin/blog-posts?locale=fr')->assertOk()
        ->assertJsonPath('data.0.title', 'Knee care')
        ->assertJsonPath('data.0.languages', ['EN', 'FR']);
    $this->actingAs($admin)->getJson('/api/admin/blog-posts?locale=ar')->assertOk()->assertJsonCount(0, 'data');
    // Search reads every language's title.
    $this->actingAs($admin)->getJson('/api/admin/blog-posts?search=genou')->assertOk()->assertJsonCount(1, 'data');

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/'.$id, [
            'intent' => 'save',
            'data' => ['blog_category_id' => $categoryId, 'translations' => [
                'en' => ['title' => 'Knee care', 'body' => 'Bend slowly.'],
                'fr' => ['title' => '', 'body' => ''],
            ]],
        ])
        ->assertOk();

    expect($post->load('translations')->languages())->toBe(['en']);
});

it('rejects markdown that has no front matter', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/import', ['markdown' => 'Just a paragraph.'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['markdown']);
});

it('reads an article into form values', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/import', ['markdown' => "---\ntitle: Hip mobility\n---\nMove the hip gently."])
        ->assertOk()
        ->assertJsonStructure(['data' => ['values', 'filled']])
        ->assertJsonPath('data.values.title', 'Hip mobility');

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/import', ['markdown' => "---\nlanguage: fr\ntitle: Mobilité de la hanche\n---\nBougez doucement."])
        ->assertOk()
        ->assertJsonPath('data.values.locale', 'fr');

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/import', ['markdown' => "---\nlanguage: de\ntitle: Hüfte\n---\nText."])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['markdown']);
});

it('forbids a therapist from the blog posts api', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)->getJson('/api/admin/blog-posts')->assertForbidden();
    $this->actingAs($therapist)->postJson('/api/admin/blog-posts', [])->assertForbidden();
    $this->actingAs($therapist)->postJson('/api/admin/blog-posts/import', ['markdown' => 'x'])->assertForbidden();
});

it('sends the blog posts page to the React shell while the preview is on', function (): void {
    config(['theralink.react_preview' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin-dashboard/blog-posts')
        ->assertOk()->assertSee('id="root"', false);
});
