<?php

use App\Domains\Users\Models\User;
use App\Filament\Admin\Resources\BlogCategoryResource;
use App\Filament\Admin\Resources\BlogPostResource;

it('allows active admins to access blog resources', function (): void {
    $admin = User::factory()->admin()->create();
    config(['theralink.react_preview' => false]);

    $this->actingAs($admin)->get(BlogPostResource::getUrl())->assertOk();
    $this->actingAs($admin)->get(BlogCategoryResource::getUrl())->assertOk();
});

it('denies non admins access to blog resources', function (): void {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist)->get(BlogPostResource::getUrl())->assertForbidden();
    $this->actingAs($therapist)->get(BlogCategoryResource::getUrl())->assertForbidden();
});

it('groups blog resources under Content, posts before categories', function (): void {
    expect(BlogPostResource::getNavigationGroup())->toBe('Content')
        ->and(BlogCategoryResource::getNavigationGroup())->toBe('Content')
        ->and(BlogPostResource::getNavigationIcon())->toBe('heroicon-o-newspaper')
        ->and(BlogCategoryResource::getNavigationIcon())->toBe('heroicon-o-tag')
        ->and(BlogPostResource::getNavigationSort())->toBeLessThan(BlogCategoryResource::getNavigationSort());
});

it('shows view on site only for published posts and a view blog header link', function (): void {
    $admin = User::factory()->admin()->create();
    $category = \App\Domains\Blog\Models\BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $make = fn (string $slug, \App\Domains\Blog\Enums\BlogPostStatus $status) => \App\Domains\Blog\Models\BlogPost::query()->create([
        'uuid' => (string) \Illuminate\Support\Str::uuid(), 'translation_group_id' => (string) \Illuminate\Support\Str::uuid(),
        'locale' => 'en', 'blog_category_id' => $category->id, 'author_id' => $admin->id, 'title' => $slug, 'slug' => $slug,
        'excerpt' => 'x', 'summary' => 'x', 'body' => 'x', 'status' => $status,
        'published_at' => $status === \App\Domains\Blog\Enums\BlogPostStatus::Published ? now() : null,
        'robots' => 'index,follow', 'created_by' => $admin->id, 'updated_by' => $admin->id,
    ]);
    $live = $make('live-post', \App\Domains\Blog\Enums\BlogPostStatus::Published);
    $draft = $make('draft-post', \App\Domains\Blog\Enums\BlogPostStatus::Draft);

    $this->actingAs($admin);
    \Livewire\Livewire::test(\App\Filament\Admin\Resources\BlogPostResource\Pages\ListBlogPosts::class)
        ->assertActionExists('viewBlog', fn ($a) => $a->getUrl() === route('blog.index', ['locale' => 'en']) && $a->shouldOpenUrlInNewTab())
        ->assertTableActionVisible('viewOnSite', $live)
        ->assertTableActionHidden('viewOnSite', $draft);
    \Livewire\Livewire::test(\App\Filament\Admin\Resources\BlogPostResource\Pages\EditBlogPost::class, ['record' => $live->getKey()])
        ->assertActionVisible('viewOnSite');
    \Livewire\Livewire::test(\App\Filament\Admin\Resources\BlogPostResource\Pages\EditBlogPost::class, ['record' => $draft->getKey()])
        ->assertActionHidden('viewOnSite');
});
