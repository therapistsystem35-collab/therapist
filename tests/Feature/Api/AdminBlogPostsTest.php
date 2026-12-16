<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

const BLOG_POST_OPTIONS_JSON = ['arabic_enabled', 'categories' => ['*' => ['id', 'name', 'slug']], 'authors', 'related_posts', 'checklist' => ['*' => ['key', 'label']], 'host', 'limits' => ['excerpt' => ['min', 'max'], 'tldr' => ['min', 'max'], 'alt' => ['max'], 'caption' => ['max'], 'related' => ['max'], 'meta_title' => ['max'], 'meta_description' => ['max', 'max_length']], 'media_template'];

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
                'title' => 'Shoulder stretches',
                'body' => 'Hold each stretch for twenty seconds.',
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
                'title' => 'Needs a cover',
                'body' => 'The body is ready.',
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
            'data' => ['*' => ['id', 'title', 'locale', 'category', 'status', 'published_at', 'updated_at', 'updated_exact', 'thumbnail', 'view_url', 'preview_url']],
            'meta' => ['total', 'per_page', 'current_page', 'last_page', 'from', 'to'],
            'blog_url',
            'options' => BLOG_POST_OPTIONS_JSON,
        ])
        ->assertJsonPath('data.0.title', 'Shoulder stretches')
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
            'data' => ['title' => 'Knee care', 'body' => 'Bend slowly.', 'blog_category_id' => $categoryId],
        ])
        ->assertCreated();
    $id = rawurlencode((string) $created->json('data.id'));

    $shown = $this->actingAs($admin)
        ->getJson('/api/admin/blog-posts/'.$id)
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'id', 'uuid', 'translation_group_id', 'locale', 'blog_category_id', 'title', 'slug', 'slug_locked', 'slug_redirects', 'excerpt',
                'tldr', 'body', 'faqs', 'blog_author_id', 'reviewer_name', 'reviewer_credentials', 'reviewed_at', 'canonical_url',
                'primary_keyword', 'related_post_ids', 'trashed', 'meta_title', 'meta_description',
                'hide_from_search', 'status', 'published_at', 'content_updated_at', 'featured_existing', 'featured_alt', 'featured_caption',
                'featured_url', 'inline_images', 'view_url', 'preview_url',
            ],
            'options' => BLOG_POST_OPTIONS_JSON,
        ])
        ->assertJsonPath('data.title', 'Knee care');

    expect(EncryptedId::decode((string) $shown->json('data.blog_category_id')))->toBe((int) $category->id)
        // the same string as the option, so the form can show it as selected
        ->and(collect($shown->json('options.categories'))->pluck('id')->all())->toContain($shown->json('data.blog_category_id'));

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/'.$id, [
            'intent' => 'save',
            'data' => ['title' => 'Knee recovery', 'body' => 'Bend slowly.', 'blog_category_id' => $categoryId, 'hide_from_search' => true],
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
        ->postJson('/api/admin/blog-posts', ['intent' => 'draft', 'data' => ['slug' => 'not a slug!']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['data.title', 'data.body', 'data.blog_category_id', 'data.slug']);

    $this->actingAs($admin)
        ->getJson('/api/admin/blog-posts?status=archived')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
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
