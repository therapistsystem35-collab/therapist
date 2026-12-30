<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Repositories;

use App\Domains\AssessmentDictionary\Models\AssessmentCategory;
use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\AssessmentDictionary\Support\AssessmentCategoryTree;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class AssessmentDictionaryRepository
{
    /** The most files one category answers with (an admin-curated folder; a guard, not a page size). */
    public const int CATEGORY_FILE_LIMIT = 500;

    /**
     * Every category with its direct file and subcategory counts, siblings in order.
     *
     * @return Collection<int, AssessmentCategory>
     */
    public function categories(): Collection
    {
        return AssessmentCategory::query()
            ->withCount(['files', 'children'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /** The hierarchy for paths and cycle checks; `$lock` holds the rows until the transaction ends. */
    public function tree(bool $lock = false): AssessmentCategoryTree
    {
        $query = AssessmentCategory::query()->select(['id', 'parent_id', 'name']);
        if ($lock) {
            $query->orderBy('id')->lockForUpdate();
        }

        $rows = $query->get();

        return new AssessmentCategoryTree(
            $rows->mapWithKeys(static fn (AssessmentCategory $row): array => [(int) $row->id => $row->parent_id === null ? null : (int) $row->parent_id])->all(),
            $rows->mapWithKeys(static fn (AssessmentCategory $row): array => [(int) $row->id => (string) $row->name])->all(),
        );
    }

    public function findCategory(int $id): AssessmentCategory
    {
        return AssessmentCategory::query()->withCount(['files', 'children'])->findOrFail($id);
    }

    public function lockCategory(int $id): ?AssessmentCategory
    {
        return AssessmentCategory::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function findFile(int $id): AssessmentFile
    {
        return AssessmentFile::query()->findOrFail($id);
    }

    /** The next free place at the end of a parent's children. */
    public function nextCategorySortOrder(?int $parentId): int
    {
        $max = AssessmentCategory::query()
            ->when($parentId === null, static fn (Builder $query) => $query->whereNull('parent_id'), static fn (Builder $query) => $query->where('parent_id', $parentId))
            ->max('sort_order');

        return $max === null ? 0 : ((int) $max) + 1;
    }

    /**
     * The categories with these ids, keyed by id.
     *
     * @param  list<int>  $ids
     * @return Collection<int, AssessmentCategory>
     */
    public function categoriesById(array $ids): Collection
    {
        return AssessmentCategory::query()->whereKey($ids)->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * A category's own files, in order.
     *
     * @return Collection<int, AssessmentFile>
     */
    public function filesInCategory(int $categoryId): Collection
    {
        return $this->ordered(AssessmentFile::query()->where('category_id', $categoryId))
            ->limit(self::CATEGORY_FILE_LIMIT)
            ->get();
    }

    /**
     * Files whose title or description contains `$search` (any case), optionally inside one category and everything
     * below it (`$categoryIds`).
     *
     * @param  list<int>|null  $categoryIds
     * @return LengthAwarePaginator<int, AssessmentFile>
     */
    public function searchFiles(string $search, ?array $categoryIds, int $perPage, int $page): LengthAwarePaginator
    {
        $query = AssessmentFile::query();

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(static function (Builder $where) use ($like): void {
                $where->whereLike('title', $like)->orWhereLike('description', $like)->orWhereLike('file_name', $like);
            });
        }

        if ($categoryIds !== null) {
            $query->whereIn('category_id', $categoryIds);
        }

        return $this->ordered($query)->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @param  Builder<AssessmentFile>  $query
     * @return Builder<AssessmentFile>
     */
    private function ordered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('title')->orderBy('id');
    }
}
