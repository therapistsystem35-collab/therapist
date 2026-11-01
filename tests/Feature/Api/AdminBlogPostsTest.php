<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;

it('saves a draft and rejects publish without a cover image', function (): void {
    $admin = User::factory()->admin()->create();
    $category = BlogCategory::query()->create([
        'slug' => 'care',
        'name_en' => 'Care',
        'name_ar' => 'Care',
        'is_active' => true,
    ]);
    $categoryId = EncryptedId::encode((int) $category->id);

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
        ->assertJsonPath('title', 'Draft saved')
        ->assertJsonPath('data.title', 'Shoulder stretches')
        ->assertJsonPath('data.status', 'Draft');

    $postId = (int) EncryptedId::decode((string) $created->json('data.id'));
    expect(BlogPost::query()->find($postId)?->slug)->toBe('shoulder-stretches');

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
        ->assertJsonPath('data.0.title', 'Shoulder stretches')
        ->assertJsonPath('data.0.category', 'Care')
        ->assertJsonPath('data.0.status', 'Draft')
        ->assertJsonPath('meta.per_page', 10);
});

it('rejects markdown that has no front matter', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-posts/import', ['markdown' => 'Just a paragraph.'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['markdown']);
});

it('forbids a therapist from the blog posts api', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)->getJson('/api/admin/blog-posts')->assertForbidden();
    $this->actingAs($therapist)->postJson('/api/admin/blog-posts', [])->assertForbidden();
});

it('sends the blog posts page to the React shell while the preview is on', function (): void {
    config(['theralink.react_preview' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin-dashboard/blog-posts')
        ->assertRedirect('/next/admin-dashboard/blog-posts');
});
