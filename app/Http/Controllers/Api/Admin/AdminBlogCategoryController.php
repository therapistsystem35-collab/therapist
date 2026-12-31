<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Actions\CreateBlogCategoryAction;
use App\Domains\Blog\Actions\DeleteBlogCategoryAction;
use App\Domains\Blog\Actions\ReorderBlogCategoriesAction;
use App\Domains\Blog\Actions\UpdateBlogCategoryAction;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Presenters\BlogCategoryPresenter;
use App\Domains\Blog\Repositories\BlogCategoryRepository;
use App\Domains\Blog\Requests\AdminBlogCategoryRules;
use App\Http\Data\Admin\Blog\BlogCategoryData;
use App\Http\Data\Admin\Blog\BlogMetaData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin blog categories.
 *
 * Field names match the form: name_en, name_ar, name_fr, description_en, description_ar, description_fr, is_active, sort_order.
 */
final class AdminBlogCategoryController
{
    public function __construct(private readonly BlogCategoryRepository $categories) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', BlogCategory::class);

        $validated = $request->validate(AdminBlogCategoryRules::list());

        return new JsonResponse([
            'data' => $this->categories->search(trim((string) ($validated['search'] ?? '')))->map(static fn (BlogCategory $category): BlogCategoryData => BlogCategoryData::forCategory($category))->values()->all(),
            'meta' => new BlogMetaData(arabicEnabled: (bool) config('blog.arabic_enabled')),
        ]);
    }

    public function show(string $category): JsonResponse
    {
        $record = $this->find($category);
        Gate::authorize('view', $record);

        return new JsonResponse([
            'data' => BlogCategoryData::forCategory($record),
            'meta' => new BlogMetaData(
                arabicEnabled: (bool) config('blog.arabic_enabled'),
                deleteBlocked: BlogCategoryPresenter::postsCount($record) > 0,
                deleteMessage: BlogCategoryPresenter::deleteMessage($record),
            ),
        ]);
    }

    public function store(Request $request, CreateBlogCategoryAction $action): JsonResponse
    {
        Gate::authorize('create', BlogCategory::class);

        $record = $action->execute($this->validated($request));

        return MutationResultResource::created((int) $record->id);
    }

    public function update(Request $request, string $category, UpdateBlogCategoryAction $action): JsonResponse
    {
        $record = $this->find($category);
        Gate::authorize('update', $record);

        $action->execute($record, $this->validated($request));

        return MutationResultResource::updated();
    }

    public function updateActive(Request $request, string $category, UpdateBlogCategoryAction $action): JsonResponse
    {
        $record = $this->find($category);
        Gate::authorize('update', $record);

        $validated = $request->validate(AdminBlogCategoryRules::active());
        $saved = $action->execute($record, ['is_active' => (bool) $validated['is_active']]);

        return MutationResultResource::of(['is_active' => (bool) $saved->is_active]);
    }

    public function reorder(Request $request, ReorderBlogCategoriesAction $action): JsonResponse
    {
        Gate::authorize('update', new BlogCategory);

        $validated = $request->validate(AdminBlogCategoryRules::reorder());
        $action->execute(array_map(
            static fn (string $id): int => EncryptedId::decode($id),
            array_values($validated['ids']),
        ));

        return MutationResultResource::updated();
    }

    public function destroy(string $category, DeleteBlogCategoryAction $action): JsonResponse
    {
        $record = $this->find($category);
        Gate::authorize('delete', $record);

        $action->execute($record);

        return MutationResultResource::deleted();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate(
            AdminBlogCategoryRules::form((bool) config('blog.arabic_enabled')),
            [],
            AdminBlogCategoryRules::formAttributes(),
        );
    }

    private function find(string $category): BlogCategory
    {
        return $this->categories->findWithPostCount(EncryptedId::decode($category));
    }
}
