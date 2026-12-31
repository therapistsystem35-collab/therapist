<?php

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 2).'/Support/BlogPosts.php';

beforeEach(function (): void {
    config(['filesystems.blog_disk' => 'r2_public']);
    Storage::fake('r2_public');
});

it('creates, lists, updates and deletes an author with a photo', function (): void {
    $admin = User::factory()->admin()->create();

    $created = $this->actingAs($admin)
        ->post('/api/admin/blog-authors', [
            'name' => 'Maya Haddad',
            'job_title' => 'Physiotherapist',
            'credentials' => 'PT, DPT',
            'bio_en' => 'Ten years with runners.',
            'linkedin_url' => 'https://www.linkedin.com/in/maya-haddad',
            'is_active' => '1',
            'photo' => UploadedFile::fake()->image('maya.jpg', 800, 600),
        ], ['Accept' => 'application/json'])
        ->assertCreated();

    $id = (string) $created->json('data.id');
    $author = BlogAuthor::query()->findOrFail(EncryptedId::decode($id));
    expect($author->slug)->toBe('maya-haddad')
        ->and($author->photo_path)->toBe("blog/authors/{$author->uuid}/photo.webp");
    Storage::disk('r2_public')->assertExists($author->photo_path);

    $this->actingAs($admin)->getJson('/api/admin/blog-authors?search=maya')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Maya Haddad')
        ->assertJsonPath('data.0.credentials', 'PT, DPT')
        ->assertJsonPath('data.0.posts_count', 0);

    $this->get(route('blog.author-photo', ['authorUuid' => $author->uuid]))->assertOk()->assertHeader('Content-Type', 'image/webp');

    $this->actingAs($admin)
        ->post('/api/admin/blog-authors/'.$id, ['name' => 'Maya Haddad', 'slug' => 'dr-maya', 'remove_photo' => '1'], ['Accept' => 'application/json'])
        ->assertOk();
    expect($author->refresh()->slug)->toBe('dr-maya')->and($author->photo_path)->toBeNull();

    $this->actingAs($admin)->deleteJson('/api/admin/blog-authors/'.$id)->assertOk();
    expect(BlogAuthor::query()->count())->toBe(0);
});

it('rejects a non-LinkedIn profile URL and a slug another author uses', function (): void {
    $admin = User::factory()->admin()->create();
    BlogAuthor::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Taken', 'slug' => 'taken']);

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-authors', ['name' => 'New', 'linkedin_url' => 'https://example.com/me'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['linkedin_url']);

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-authors', ['name' => 'New', 'slug' => 'taken'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});

it('blocks deleting an author credited on a post, even a trashed one', function (): void {
    $admin = User::factory()->admin()->create();
    $author = BlogAuthor::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Credited', 'slug' => 'credited']);
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'Care', 'is_active' => true]);
    $post = createBlogPost([
        'uuid' => (string) Str::uuid(), 'translation_group_id' => (string) Str::uuid(), 'locale' => 'en',
        'blog_category_id' => $category->id, 'author_id' => $admin->id, 'blog_author_id' => $author->id,
        'title' => 'A post', 'slug' => 'a-post', 'excerpt' => 'x', 'tldr' => '', 'body' => 'x',
        'status' => BlogPostStatus::Draft, 'robots' => 'index,follow', 'created_by' => $admin->id, 'updated_by' => $admin->id,
    ]);
    $post->delete();

    $this->actingAs($admin)
        ->deleteJson('/api/admin/blog-authors/'.EncryptedId::encode((int) $author->id))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['author']);
});

it('keeps authors to admins', function (): void {
    $this->actingAs(User::factory()->create())->getJson('/api/admin/blog-authors')->assertForbidden();
});

it('saves the post SEO fields from the editor and restores a trashed post', function (): void {
    $admin = User::factory()->admin()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'Care', 'is_active' => true]);
    $author = BlogAuthor::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Maya', 'slug' => 'maya']);
    $other = createBlogPost([
        'uuid' => (string) Str::uuid(), 'translation_group_id' => (string) Str::uuid(), 'locale' => 'en',
        'blog_category_id' => $category->id, 'author_id' => $admin->id, 'title' => 'Other', 'slug' => 'other',
        'excerpt' => 'x', 'tldr' => '', 'body' => 'x', 'status' => BlogPostStatus::Draft, 'robots' => 'index,follow',
        'created_by' => $admin->id, 'updated_by' => $admin->id,
    ]);

    $created = $this->actingAs($admin)->postJson('/api/admin/blog-posts', [
        'intent' => 'draft',
        'data' => [
            'translations' => ['en' => [
                'title' => 'Knee rehab',
                'body' => 'Load slowly.',
                'tldr' => 'Start with walking.',
                'primary_keyword' => 'knee rehab',
                'faqs' => [['question' => 'Q?', 'answer' => 'A.']],
            ]],
            'blog_category_id' => EncryptedId::encode((int) $category->id),
            'blog_author_id' => EncryptedId::encode((int) $author->id),
            'reviewer_name' => 'Karim',
            'reviewed_at' => '2026-11-01',
            'canonical_url' => 'https://medium.com/@theralink/knee',
            'related_post_ids' => [EncryptedId::encode((int) $other->id)],
        ],
    ])->assertCreated();

    $id = (string) $created->json('data.id');
    $post = BlogPost::query()->findOrFail(EncryptedId::decode($id));
    expect($post->blog_author_id)->toBe($author->id)
        ->and($post->tldr)->toBe('Start with walking.')
        ->and($post->reviewed_at?->format('Y-m-d'))->toBe('2026-11-01')
        ->and($post->canonical_url)->toBe('https://medium.com/@theralink/knee')
        ->and($post->primary_keyword)->toBe('knee rehab')
        ->and($post->relatedPosts()->pluck('related_post_id')->all())->toBe([$other->id])
        ->and($post->faqs)->toEqual([['question' => 'Q?', 'answer' => 'A.']]);

    $shown = $this->actingAs($admin)->getJson('/api/admin/blog-posts/'.$id)->assertOk();
    expect(EncryptedId::decode((string) $shown->json('data.blog_author_id')))->toBe($author->id)
        ->and(array_map(fn (string $key): int => EncryptedId::decode($key), $shown->json('data.related_post_ids')))->toBe([$other->id]);

    $this->actingAs($admin)->deleteJson('/api/admin/blog-posts/'.$id)->assertOk();
    $this->actingAs($admin)->getJson('/api/admin/blog-posts?status=trashed')->assertOk()->assertJsonPath('data.0.trashed', true);

    $this->actingAs($admin)->postJson('/api/admin/blog-posts/'.$id.'/restore')->assertOk();
    expect(BlogPost::query()->whereKey($post->id)->exists())->toBeTrue();
});
