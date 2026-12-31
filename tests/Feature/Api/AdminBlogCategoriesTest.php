<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

const BLOG_CATEGORY_JSON = ['id', 'name_en', 'name_ar', 'slug', 'description_en', 'description_ar', 'is_active', 'sort_order', 'posts_count'];

it('creates, updates, toggles, reorders, and deletes a category', function (): void {
    $admin = User::factory()->admin()->create();

    $created = $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories', ['name_en' => 'Shoulder care'])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    $id = (int) EncryptedId::decode((string) $created->json('data.id'));
    $category = BlogCategory::query()->findOrFail($id);
    expect($category->name_en)->toBe('Shoulder care')
        ->and($category->slug)->toBe('shoulder-care')
        ->and($category->name_ar)->toBe('Shoulder care')
        ->and($category->is_active)->toBeTrue();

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
        ->assertExactJson(['data' => ['updated' => true]]);

    $category->refresh();
    expect($category->slug)->toBe('shoulder-care')
        ->and($category->name_en)->toBe('Shoulder recovery')
        ->and($category->name_ar)->toBe('Shoulder recovery')
        ->and($category->is_active)->toBeFalse()
        ->and($category->sort_order)->toBe(4);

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
        ->assertExactJson(['data' => ['updated' => true]]);

    expect(BlogCategory::query()->find(EncryptedId::decode((string) $second->json('data.id')))?->sort_order)->toBe(0)
        ->and(BlogCategory::query()->find($id)?->sort_order)->toBe(1);

    $this->actingAs($admin)
        ->deleteJson('/api/admin/blog-categories/'.rawurlencode((string) $created->json('data.id')))
        ->assertOk()
        ->assertExactJson(['data' => ['deleted' => true]]);

    expect(BlogCategory::query()->find($id))->toBeNull();
});

it('lists categories and shows one with the delete notice', function (): void {
    $admin = User::factory()->admin()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'Care', 'is_active' => true]);
    BlogCategory::query()->create(['slug' => 'knees', 'name_en' => 'Knees', 'name_ar' => 'Knees', 'is_active' => true]);

    $this->actingAs($admin)
        ->getJson('/api/admin/blog-categories?search=car')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => BLOG_CATEGORY_JSON], 'meta' => ['arabic_enabled']])
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'care');

    $this->actingAs($admin)
        ->getJson('/api/admin/blog-categories/'.rawurlencode(EncryptedId::encode((int) $category->id)))
        ->assertOk()
        ->assertJsonStructure(['data' => BLOG_CATEGORY_JSON, 'meta' => ['arabic_enabled', 'delete_blocked', 'delete_message']])
        ->assertJsonPath('data.name_en', 'Care')
        ->assertJsonPath('meta.delete_blocked', false)
        ->assertJsonPath('meta.delete_message', 'This cannot be undone.');
});

it('rejects an invalid category with stable field names', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories', ['name_en' => '', 'sort_order' => -1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name_en', 'sort_order']);

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories/reorder', ['ids' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ids']);
});

it('saves nothing when a reorder names an unknown category', function (): void {
    $admin = User::factory()->admin()->create();
    $first = BlogCategory::query()->create(['slug' => 'first', 'name_en' => 'First', 'name_ar' => 'First', 'is_active' => true, 'sort_order' => 0]);
    $second = BlogCategory::query()->create(['slug' => 'second', 'name_en' => 'Second', 'name_ar' => 'Second', 'is_active' => true, 'sort_order' => 1]);

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories/reorder', [
            'ids' => [EncryptedId::encode((int) $second->id), EncryptedId::encode((int) $first->id), EncryptedId::encode(999_999)],
        ])
        ->assertNotFound();

    expect($first->fresh()->sort_order)->toBe(0)
        ->and($second->fresh()->sort_order)->toBe(1);
});

it('reorders in one write and leaves a category already in place untouched', function (): void {
    $admin = User::factory()->admin()->create();
    $a = BlogCategory::query()->create(['slug' => 'a', 'name_en' => 'A', 'name_ar' => 'A', 'is_active' => true, 'sort_order' => 0]);
    $b = BlogCategory::query()->create(['slug' => 'b', 'name_en' => 'B', 'name_ar' => 'B', 'is_active' => true, 'sort_order' => 1]);
    $c = BlogCategory::query()->create(['slug' => 'c', 'name_en' => 'C', 'name_ar' => 'C', 'is_active' => true, 'sort_order' => 2]);
    BlogCategory::query()->whereKey([$a->id, $b->id, $c->id])->update(['updated_at' => '2026-01-01 00:00:00']);

    $this->actingAs($admin)
        ->postJson('/api/admin/blog-categories/reorder', [
            'ids' => [EncryptedId::encode((int) $c->id), EncryptedId::encode((int) $b->id), EncryptedId::encode((int) $a->id)],
        ])
        ->assertOk();

    expect($c->fresh()->sort_order)->toBe(0)
        ->and($b->fresh()->sort_order)->toBe(1)
        ->and($a->fresh()->sort_order)->toBe(2)
        ->and($b->fresh()->updated_at?->toDateTimeString())->toBe('2026-01-01 00:00:00')
        ->and($a->fresh()->updated_at?->toDateTimeString())->not->toBe('2026-01-01 00:00:00');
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
        'tldr' => 'x',
        'body' => 'x',
        'status' => BlogPostStatus::Draft,
        'robots' => 'index,follow',
        'created_by' => $admin->id,
        'updated_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/blog-categories/'.rawurlencode(EncryptedId::encode((int) $category->id)))
        ->assertOk()
        ->assertJsonPath('meta.delete_blocked', true)
        ->assertJsonPath('meta.delete_message', 'This category is used by 1 post, so it cannot be deleted.');

    $this->actingAs($admin)
        ->deleteJson('/api/admin/blog-categories/'.rawurlencode(EncryptedId::encode((int) $category->id)))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['category' => 'This category is used by 1 post and cannot be deleted. Move or delete those posts first.']);

    expect(BlogCategory::query()->find($category->id))->not->toBeNull();
});

it('forbids a therapist from the blog categories api', function (): void {
    $therapist = User::factory()->therapist()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'Care', 'is_active' => true]);
    $id = rawurlencode(EncryptedId::encode((int) $category->id));

    $this->actingAs($therapist)->getJson('/api/admin/blog-categories')->assertForbidden();
    $this->actingAs($therapist)->getJson('/api/admin/blog-categories/'.$id)->assertForbidden();
    $this->actingAs($therapist)->postJson('/api/admin/blog-categories', ['name_en' => 'Mine'])->assertForbidden();
    $this->actingAs($therapist)->putJson('/api/admin/blog-categories/'.$id, ['name_en' => 'Mine'])->assertForbidden();
    $this->actingAs($therapist)->deleteJson('/api/admin/blog-categories/'.$id)->assertForbidden();

    expect(BlogCategory::query()->find($category->id)?->name_en)->toBe('Care');
});

it('sends the blog categories page to the React shell while the preview is on', function (): void {
    config(['theralink.react_preview' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin-dashboard/blog-categories')
        ->assertOk()->assertSee('id="root"', false);
});
