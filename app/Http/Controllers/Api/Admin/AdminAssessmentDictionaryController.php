<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\AssessmentDictionary\Actions\DeleteAssessmentCategoryAction;
use App\Domains\AssessmentDictionary\Actions\DeleteAssessmentFileAction;
use App\Domains\AssessmentDictionary\Actions\ReorderAssessmentCategoriesAction;
use App\Domains\AssessmentDictionary\Actions\SaveAssessmentCategoryAction;
use App\Domains\AssessmentDictionary\Actions\SaveAssessmentFileAction;
use App\Domains\AssessmentDictionary\Models\AssessmentCategory;
use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\AssessmentDictionary\Repositories\AssessmentDictionaryRepository;
use App\Domains\AssessmentDictionary\Requests\AssessmentDictionaryRules;
use App\Domains\AssessmentDictionary\Support\AssessmentDictionaryStorage;
use App\Http\Data\Shared\AssessmentDictionary\AssessmentCategoryNodeData;
use App\Http\Data\Shared\AssessmentDictionary\AssessmentDocumentData;
use App\Http\Data\Shared\AssessmentDictionary\AssessmentUploadLimitsData;
use App\Http\Data\Shared\DocumentUrlData;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Admin assessment dictionary (/api/admin/assessment-dictionary/*): the category tree (create, rename, move,
 * reorder, delete when empty) and its documents (upload, edit, move, replace, delete, open). Physios read the same
 * data through PhysioLibraryController.
 */
final class AdminAssessmentDictionaryController
{
    private const int PER_PAGE = 25;

    public function __construct(private readonly AssessmentDictionaryRepository $repository) {}

    public function categories(): JsonResponse
    {
        Gate::authorize('viewAny', AssessmentCategory::class);

        return new JsonResponse([
            'data' => $this->repository->categories()->map(AssessmentCategoryNodeData::forCategory(...))->values()->all(),
            'meta' => AssessmentUploadLimitsData::current(),
        ]);
    }

    public function storeCategory(Request $request, SaveAssessmentCategoryAction $action): JsonResponse
    {
        Gate::authorize('create', AssessmentCategory::class);

        $validated = $request->validate(AssessmentDictionaryRules::category());
        $category = $action->execute(null, (string) $validated['name'], self::optionalId($validated['parent_id'] ?? null, 'parent_id'));

        return MutationResultResource::created((int) $category->id);
    }

    public function updateCategory(Request $request, string $category, SaveAssessmentCategoryAction $action): JsonResponse
    {
        $record = $this->repository->findCategory(EncryptedId::decode($category));
        Gate::authorize('update', $record);

        $validated = $request->validate(AssessmentDictionaryRules::category());
        $action->execute($record, (string) $validated['name'], self::optionalId($validated['parent_id'] ?? null, 'parent_id'));

        return MutationResultResource::updated();
    }

    public function reorderCategories(Request $request, ReorderAssessmentCategoriesAction $action): JsonResponse
    {
        Gate::authorize('update', new AssessmentCategory);

        $validated = $request->validate(AssessmentDictionaryRules::reorder());
        $action->execute(array_map(
            static fn (string $id): int => EncryptedId::decode($id),
            array_values($validated['ids']),
        ));

        return MutationResultResource::updated();
    }

    public function destroyCategory(string $category, DeleteAssessmentCategoryAction $action): JsonResponse
    {
        $record = $this->repository->findCategory(EncryptedId::decode($category));
        Gate::authorize('delete', $record);

        $action->execute($record);

        return MutationResultResource::deleted();
    }

    public function files(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AssessmentFile::class);

        $validated = $request->validate(AssessmentDictionaryRules::fileList());
        $tree = $this->repository->tree();
        $categoryId = self::optionalId($validated['category'] ?? null, 'category');
        $categoryIds = $categoryId === null ? null : [$categoryId, ...$tree->descendantIds($categoryId)];
        $search = trim((string) ($validated['search'] ?? ''));
        $page = (int) ($validated['page'] ?? 1);

        $paginator = $this->repository->searchFiles($search, $categoryIds, self::PER_PAGE, $page);
        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $paginator = $this->repository->searchFiles($search, $categoryIds, self::PER_PAGE, 1);
        }

        return new JsonResponse([
            'data' => array_map(
                static fn (AssessmentFile $file): AssessmentDocumentData => AssessmentDocumentData::forFile($file, $tree),
                array_values($paginator->items()),
            ),
            'meta' => NumberedPageMeta::withRange($paginator),
        ]);
    }

    /** One folder's own documents (not its subfolders'), in order: the explorer's file list. */
    public function categoryFiles(string $category): JsonResponse
    {
        $record = $this->repository->findCategory(EncryptedId::decode($category));
        Gate::authorize('view', $record);

        $tree = $this->repository->tree();

        return new JsonResponse([
            'data' => $this->repository->filesInCategory((int) $record->id)
                ->map(static fn (AssessmentFile $file): AssessmentDocumentData => AssessmentDocumentData::forFile($file, $tree))
                ->values()
                ->all(),
        ]);
    }

    public function storeFile(Request $request, SaveAssessmentFileAction $action): JsonResponse
    {
        Gate::authorize('create', AssessmentFile::class);

        $validated = $request->validate(AssessmentDictionaryRules::file(creating: true), [], AssessmentDictionaryRules::fileAttributes());
        $file = $action->execute(
            null,
            self::requiredId((string) $validated['category_id'], 'category_id'),
            (string) $validated['title'],
            $validated['description'] ?? null,
            isset($validated['sort_order']) ? (int) $validated['sort_order'] : null,
            self::upload($request),
        );

        return MutationResultResource::created((int) $file->id);
    }

    public function updateFile(Request $request, string $file, SaveAssessmentFileAction $action): JsonResponse
    {
        $record = $this->repository->findFile(EncryptedId::decode($file));
        Gate::authorize('update', $record);

        $validated = $request->validate(AssessmentDictionaryRules::file(creating: false), [], AssessmentDictionaryRules::fileAttributes());
        $action->execute(
            $record,
            self::requiredId((string) $validated['category_id'], 'category_id'),
            (string) $validated['title'],
            $validated['description'] ?? null,
            isset($validated['sort_order']) ? (int) $validated['sort_order'] : null,
            self::upload($request),
        );

        return MutationResultResource::updated();
    }

    public function destroyFile(string $file, DeleteAssessmentFileAction $action): JsonResponse
    {
        $record = $this->repository->findFile(EncryptedId::decode($file));
        Gate::authorize('delete', $record);

        $action->execute($record);

        return MutationResultResource::deleted();
    }

    /** `?inline=1` opens a PDF or image in the tab instead of saving it. */
    public function fileUrl(Request $request, string $file): JsonResponse
    {
        $record = $this->repository->findFile(EncryptedId::decode($file));
        Gate::authorize('download', $record);

        $validated = $request->validate(AssessmentDictionaryRules::link());

        return new JsonResponse(['data' => new DocumentUrlData(
            AssessmentDictionaryStorage::temporaryUrl($record, (bool) ($validated['inline'] ?? false)),
        )]);
    }

    private static function upload(Request $request): ?UploadedFile
    {
        $file = $request->file('file');

        return $file instanceof UploadedFile ? $file : null;
    }

    private static function optionalId(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::requiredId((string) $value, $field);
    }

    private static function requiredId(string $value, string $field): int
    {
        return EncryptedId::tryDecode($value)
            ?? throw ValidationException::withMessages([$field => 'Choose a category from the list.']);
    }
}
