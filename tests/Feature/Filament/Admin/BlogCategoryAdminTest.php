<?php

use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Resources\BlogCategoryResource\Pages\CreateBlogCategory;
use App\Filament\Admin\Resources\BlogCategoryResource\Pages\EditBlogCategory;
use App\Filament\Admin\Resources\BlogCategoryResource\Pages\ListBlogCategories;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['blog.arabic_enabled' => true]);
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

function blogCategoryWithPosts(User $admin, int $posts): BlogCategory
{
    $category = BlogCategory::query()->create(['slug' => 'used', 'name_en' => 'Used', 'name_ar' => 'مستخدم', 'is_active' => true]);
    foreach (range(1, $posts) as $n) {
        BlogPost::query()->create([
            'uuid' => (string) Str::uuid(), 'translation_group_id' => (string) Str::uuid(), 'locale' => 'en',
            'blog_category_id' => $category->id, 'author_id' => $admin->id, 'title' => "Post {$n}", 'slug' => "post-{$n}",
            'excerpt' => 'x', 'summary' => 'x', 'body' => 'x', 'status' => BlogPostStatus::Draft, 'robots' => 'index,follow',
            'created_by' => $admin->id, 'updated_by' => $admin->id,
        ]);
    }

    return $category;
}

it('shows friendly empty state and plain column labels on the category list', function (): void {
    Livewire::test(ListBlogCategories::class)
        ->assertSee('No categories yet')
        ->assertSee('Categories group your posts on the blog, so readers can find related articles.')
        ->assertSee('Create category');

    BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);

    Livewire::test(ListBlogCategories::class)
        ->assertSee('Name (English)')->assertSee('Name (Arabic)')->assertSee('Posts')->assertSee('Active')
        ->assertTableColumnExists('is_active')
        ->assertTableActionExists('delete');

    $visibleText = strip_tags(Livewire::test(ListBlogCategories::class)->html());
    foreach (['name_en', 'name_ar', 'posts_count', 'is_active', 'sort_order'] as $raw) {
        expect($visibleText)->not->toContain($raw);
    }
});

it('creates a category from only its English and Arabic names with automatic defaults', function (): void {
    Livewire::test(CreateBlogCategory::class)
        ->assertSee('Name (English)')->assertSee('Name (Arabic)')->assertSee('More options')->assertSee('Active')
        ->assertDontSee('Slug')
        ->assertDontSee('Sort order')
        ->assertDontSee('Name en')
        ->fillForm(['name_en' => 'Patient Care Tips', 'name_ar' => 'نصائح رعاية المرضى'])
        ->call('create')->assertHasNoFormErrors();

    $category = BlogCategory::query()->firstOrFail();
    expect($category->slug)->toBe('patient-care-tips')->and($category->sort_order)->toBe(0)
        ->and($category->is_active)->toBeTrue();
});

it('makes the category list reorderable by sort_order', function (): void {
    BlogCategory::query()->create(['slug' => 'a', 'name_en' => 'A', 'name_ar' => 'أ', 'is_active' => true, 'sort_order' => 1]);
    $component = Livewire::test(ListBlogCategories::class);

    expect($component->instance()->getTable()->getReorderColumn())->toBe('sort_order');
});

it('blocks deleting a category that has posts and names how many', function (): void {
    $category = blogCategoryWithPosts($this->admin, 3);

    Livewire::test(ListBlogCategories::class)
        ->callTableAction('delete', $category)
        ->assertNotified('Category not deleted');
    expect(BlogCategory::query()->whereKey($category->id)->exists())->toBeTrue();

    Livewire::test(EditBlogCategory::class, ['record' => $category->getKey()])
        ->callAction('delete')
        ->assertNotified('Category not deleted');

    expect(fn () => app(\App\Domains\Blog\Actions\DeleteBlogCategoryAction::class)->execute($category))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'used by 3 posts');
});

it('deletes an unused category', function (): void {
    $category = BlogCategory::query()->create(['slug' => 'empty', 'name_en' => 'Empty', 'name_ar' => 'فارغ', 'is_active' => true]);

    Livewire::test(ListBlogCategories::class)->callTableAction('delete', $category)->assertNotified('Category deleted');
    expect(BlogCategory::query()->count())->toBe(0);
});
