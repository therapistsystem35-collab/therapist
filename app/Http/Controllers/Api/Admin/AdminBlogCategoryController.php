<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Actions\CreateBlogCategoryAction;
use App\Domains\Blog\Actions\DeleteBlogCategoryAction;
use App\Domains\Blog\Actions\UpdateBlogCategoryAction;
use App\Domains\Blog\Models\BlogCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin blog categories (Filament BlogCategoryResource).
 *
 * Field names match the resource form: name_en, name_ar, description_en, description_ar, is_active, sort_order.
 */
final class AdminBlogCategoryController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', BlogCategory::class);

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $query = BlogCategory::query()->withCount('posts')->orderBy('sort_order')->orderBy('name_en');

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('name_en', 'ilike', $like)
                    ->orWhere('name_ar', 'ilike', $like)
                    ->orWhere('slug', 'ilike', $like);
            });
        }

        return response()->json([
            'data' => $query->get()->map(fn (BlogCategory $category): array => $this->present($category))->values()->all(),
            'meta' => [
                'arabic_enabled' => (bool) config('blog.arabic_enabled'),
            ],
        ]);
    }

    public function show(string $category): JsonResponse
    {
        $record = $this->find($category);
        Gate::authorize('view', $record);

        return response()->json([
            'data' => $this->present($record),
            'meta' => [
                'arabic_enabled' => (bool) config('blog.arabic_enabled'),
                'delete_blocked' => $record->posts()->exists(),
                'delete_message' => $this->deleteMessage($record),
            ],
        ]);
    }

    public function store(Request $request, CreateBlogCategoryAction $action): JsonResponse
    {
        Gate::authorize('create', BlogCategory::class);

        $data = $this->validated($request);
        $data['slug'] = Str::slug((string) $data['name_en']);
        $this->assertSlugAvailable($data['slug']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $record = $action->execute($data);

        return response()->json([
            'title' => 'Category created',
            'data' => $this->present($record),
        ], 201);
    }

    public function update(Request $request, string $category, UpdateBlogCategoryAction $action): JsonResponse
    {
        $record = $this->find($category);
        Gate::authorize('update', $record);

        $data = $this->validated($request);
        unset($data['slug']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? $record->sort_order);
        $data['is_active'] = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $record->is_active;

        $saved = $action->execute($record, $data);

        return response()->json([
            'title' => 'Category saved',
            'data' => $this->present($saved),
        ]);
    }

    public function updateActive(Request $request, string $category, UpdateBlogCategoryAction $action): JsonResponse
    {
        $record = $this->find($category);
        Gate::authorize('update', $record);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $saved = $action->execute($record, ['is_active' => (bool) $validated['is_active']]);

        return response()->json([
            'data' => $this->present($saved),
        ]);
    }

    public function reorder(Request $request): JsonResponse
    {
        Gate::authorize('update', new BlogCategory);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string', 'max:2048'],
        ]);

        foreach (array_values($validated['ids']) as $index => $encrypted) {
            $record = $this->find($encrypted);
            $record->forceFill(['sort_order' => $index])->save();
        }

        return response()->json(['title' => 'Order saved']);
    }

    public function destroy(string $category, DeleteBlogCategoryAction $action): JsonResponse
    {
        $record = $this->find($category);
        Gate::authorize('delete', $record);

        try {
            $action->execute($record);
        } catch (ValidationException $exception) {
            return response()->json([
                'title' => 'Category not deleted',
                'body' => (string) collect($exception->errors())->flatten()->first(),
            ], 422);
        }

        return response()->json(['title' => 'Category deleted']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $arabic = (bool) config('blog.arabic_enabled');
        $validated = $request->validate([
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => [$arabic ? 'required' : 'nullable', 'string', 'max:120'],
            'description_en' => ['nullable', 'string'],
            'description_ar' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ], [], [
            'name_en' => 'name (English)',
            'name_ar' => 'name (Arabic)',
            'description_en' => 'description (English)',
            'description_ar' => 'description (Arabic)',
            'sort_order' => 'order',
        ]);

        if (! filled($validated['name_ar'] ?? null)) {
            $validated['name_ar'] = (string) $validated['name_en'];
        }

        return $validated;
    }

    private function assertSlugAvailable(string $slug): void
    {
        if ($slug === '' || BlogCategory::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'name_en' => 'A category with this name already exists.',
            ]);
        }
    }

    private function find(string $category): BlogCategory
    {
        return BlogCategory::query()->withCount('posts')->findOrFail(EncryptedId::decode($category));
    }

    private function deleteMessage(BlogCategory $category): string
    {
        $count = (int) ($category->posts_count ?? $category->posts()->count());
        if ($count > 0) {
            return sprintf('This category is used by %d %s, so it cannot be deleted.', $count, $count === 1 ? 'post' : 'posts');
        }

        return 'This cannot be undone.';
    }

    /**
     * @return array<string, mixed>
     */
    private function present(BlogCategory $category): array
    {
        return [
            'id' => EncryptedId::encode((int) $category->id),
            'name_en' => (string) $category->name_en,
            'name_ar' => (string) $category->name_ar,
            'slug' => (string) $category->slug,
            'description_en' => $category->description_en,
            'description_ar' => $category->description_ar,
            'is_active' => (bool) $category->is_active,
            'sort_order' => (int) $category->sort_order,
            'posts_count' => (int) ($category->posts_count ?? $category->posts()->count()),
        ];
    }
}
