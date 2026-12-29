<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Actions\CreateBlogAuthorAction;
use App\Domains\Blog\Actions\DeleteBlogAuthorAction;
use App\Domains\Blog\Actions\UpdateBlogAuthorAction;
use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Repositories\BlogAuthorRepository;
use App\Domains\Blog\Requests\AdminBlogAuthorRules;
use App\Http\Data\Admin\Blog\BlogAuthorData;
use App\Http\Data\Admin\Blog\BlogMetaData;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Admin blog authors (the public experts posts are credited to), under Blog posts → Authors in the admin SPA.
 * Create and update are multipart so the form can send the photo; update also accepts POST for that reason.
 */
final class AdminBlogAuthorController
{
    public function __construct(private readonly BlogAuthorRepository $authors) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', BlogAuthor::class);

        $validated = $request->validate(AdminBlogAuthorRules::list());

        return new JsonResponse([
            'data' => $this->authors->search(trim((string) ($validated['search'] ?? '')))->map(static fn (BlogAuthor $author): BlogAuthorData => BlogAuthorData::forAuthor($author))->values()->all(),
            'meta' => new BlogMetaData(arabicEnabled: (bool) config('blog.arabic_enabled')),
        ]);
    }

    public function show(string $author): JsonResponse
    {
        $record = $this->find($author);
        Gate::authorize('view', $record);

        return new JsonResponse([
            'data' => BlogAuthorData::forAuthor($record),
            'meta' => new BlogMetaData(arabicEnabled: (bool) config('blog.arabic_enabled')),
        ]);
    }

    public function store(Request $request, CreateBlogAuthorAction $action): JsonResponse
    {
        Gate::authorize('create', BlogAuthor::class);

        $data = $this->validated($request);
        $record = $action->execute($data, self::photo($request));

        return MutationResultResource::created((int) $record->id);
    }

    public function update(Request $request, string $author, UpdateBlogAuthorAction $action): JsonResponse
    {
        $record = $this->find($author);
        Gate::authorize('update', $record);

        $data = $this->validated($request);
        $action->execute($record, $data, self::photo($request), (bool) ($data['remove_photo'] ?? false));

        return MutationResultResource::updated();
    }

    public function updateActive(Request $request, string $author, UpdateBlogAuthorAction $action): JsonResponse
    {
        $record = $this->find($author);
        Gate::authorize('update', $record);

        $validated = $request->validate(AdminBlogAuthorRules::active());
        $saved = $action->setActive($record, (bool) $validated['is_active']);

        return MutationResultResource::of(['is_active' => (bool) $saved->is_active]);
    }

    public function destroy(string $author, DeleteBlogAuthorAction $action): JsonResponse
    {
        $record = $this->find($author);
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
            AdminBlogAuthorRules::form(),
            AdminBlogAuthorRules::messages(),
            AdminBlogAuthorRules::formAttributes(),
        );
    }

    private static function photo(Request $request): ?UploadedFile
    {
        $file = $request->file('photo');

        return $file instanceof UploadedFile ? $file : null;
    }

    private function find(string $author): BlogAuthor
    {
        return $this->authors->findWithPostCount(EncryptedId::decode($author));
    }
}
