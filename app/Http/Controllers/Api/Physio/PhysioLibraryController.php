<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\AssessmentDictionary\Models\AssessmentCategory;
use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\AssessmentDictionary\Repositories\AssessmentDictionaryRepository;
use App\Domains\AssessmentDictionary\Requests\AssessmentDictionaryRules;
use App\Domains\AssessmentDictionary\Support\AssessmentDictionaryStorage;
use App\Http\Data\Shared\AssessmentDictionary\AssessmentCategoryNodeData;
use App\Http\Data\Shared\AssessmentDictionary\AssessmentDocumentData;
use App\Http\Data\Shared\DocumentUrlData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The physio "Library" (/api/physio/library/*): the admins' assessment dictionary, read-only. The category tree,
 * one category's documents or a search across all of them, and a short-lived link to open or download one.
 */
final class PhysioLibraryController
{
    private const int SEARCH_LIMIT = 50;

    public function __construct(private readonly AssessmentDictionaryRepository $repository) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', AssessmentCategory::class);

        return new JsonResponse([
            'data' => $this->repository->categories()->map(AssessmentCategoryNodeData::forCategory(...))->values()->all(),
        ]);
    }

    /** `?category=` lists that category's own documents; `?search=` searches every category (first 50 matches). */
    public function files(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AssessmentFile::class);

        $validated = $request->validate(AssessmentDictionaryRules::libraryFiles());
        $search = trim((string) ($validated['search'] ?? ''));
        $category = (string) ($validated['category'] ?? '');
        $tree = $this->repository->tree();

        if ($search !== '') {
            $files = $this->repository->searchFiles($search, null, self::SEARCH_LIMIT, 1)->items();
        } elseif ($category !== '') {
            $files = $this->repository->filesInCategory(EncryptedId::decode($category))->all();
        } else {
            $files = [];
        }

        return new JsonResponse([
            'data' => array_map(
                static fn (AssessmentFile $file): AssessmentDocumentData => AssessmentDocumentData::forFile($file, $tree),
                array_values($files),
            ),
        ]);
    }

    /** `?inline=1` opens a PDF or image in the tab instead of saving it under its original name. */
    public function url(Request $request, string $file): JsonResponse
    {
        $record = $this->repository->findFile(EncryptedId::decode($file));
        Gate::authorize('download', $record);

        $validated = $request->validate(AssessmentDictionaryRules::link());

        return new JsonResponse(['data' => new DocumentUrlData(
            AssessmentDictionaryStorage::temporaryUrl($record, (bool) ($validated['inline'] ?? false)),
        )]);
    }
}
