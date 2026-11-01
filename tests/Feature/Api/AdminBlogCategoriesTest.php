<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

it('creates, updates, toggles, reorders, and deletes a category', function (): void {
    $admin = User::factory()->admin()->create();

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories', ['name_en' => 'Shoulder care'])
        ->assertCreated()
        ->assertJsonPath('title', 'Category created')
        ->assertJsonPath('data.name_en', 'Shoulder care')
        ->assertJsonPath('data.slug', 'shoulder-care')
        ->assertJsonPath('data.name_ar', 'Shoulder care');

    $id = (int) EncryptedId::decode((string) $created->json('data.id'));
    expect(BlogCategory::query()->find($id)?->name_en)->toBe('Shoulder care');

    $second = $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories', ['name_en' => 'Knee care'])
        ->assertCreated();

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories', ['name_en' => 'Shoulder care'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name_en']);

    $this->actingAs($admin)
        ->putJson('/api/admin/blog-categories/'.rawurlencode((string) $created->json('data.id')), [
            'name_en' => 'Shoulder recovery',
            'description_en' => 'Exercises for the shoulder.',
            'is_active' => false,
            'sort_order' => 4,
        ])
        ->assertOk()
        ->assertJsonPath('title', 'Category saved')
        ->assertJsonPath('data.slug', 'shoulder-care')
        ->assertJsonPath('data.is_active', false);

    $this->actingAs($admin)
        ->patchJson('/api/admin/blog-categories/'.rawurlencode((string) $created->json('data.id')).'/active', [
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.is_active', true);

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories/reorder', [
            'ids' => [$second->json('data.id'), $created->json('data.id')],
        ])
        ->assertOk()
        ->assertJsonPath('title', 'Order saved');

    expect(BlogCategory::query()->find(EncryptedId::decode((string) $second->json('data.id')))?->sort_order)->toBe(0)
        ->and(BlogCategory::query()->find($id)?->sort_order)->toBe(1);

    $this->actingAs($admin)
        ->deleteJson('/api/admin/blog-categories/'.rawurlencode((string) $created->json('data.id')))
        ->assertOk()
        ->assertJsonPath('title', 'Category deleted');

    expect(BlogCategory::query()->find($id))->toBeNull();
});

it('refuses to delete a category that still has posts', function (): void {
    $admin = User::factory()->admin()->create();
    $category = BlogCategory::query()->create([
        'slug' => 'used-category',
        'name_en' => 'Used',
        'name_ar' => 'Used',
        'is_active' => true,
    ]);
    BlogPost::query()->create([
        'uuid' => (string) Str::uuid(),
        'translation_group_id' => (string) Str::uuid(),
        'locale' => 'en',
        'blog_category_id' => $category->id,
        'author_id' => $admin->id,
        'title' => 'A post',
        'slug' => 'a-post',
        'excerpt' => 'x',
        'summary' => 'x',
        'body' => 'x',
        'status' => BlogPostStatus::Draft,
        'robots' => 'index,follow',
        'created_by' => $admin->id,
        'updated_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->deleteJson('/api/admin/blog-categories/'.rawurlencode(EncryptedId::encode((int) $category->id)))
        ->assertUnprocessable()
        ->assertJsonPath('title', 'Category not deleted')
        ->assertJsonPath('body', 'This category is used by 1 post and cannot be deleted. Move or delete those posts first.');

    expect(BlogCategory::query()->find($category->id))->not->toBeNull();
});

it('forbids a therapist from the blog categories api', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)->getJson('/api/admin/blog-categories')->assertForbidden();
});

it('sends the blog categories page to the React shell while the preview is on', function (): void {
    config(['theralink.react_preview' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin-dashboard/blog-categories')
        ->assertRedirect('/next/admin-dashboard/blog-categories');
});
