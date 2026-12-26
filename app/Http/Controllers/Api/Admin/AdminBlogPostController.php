<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Actions\CreateBlogPostAction;
use App\Domains\Blog\Actions\DeleteBlogPostAction;
use App\Domains\Blog\Actions\PublishBlogPostAction;
use App\Domains\Blog\Actions\RestoreBlogPostAction;
use App\Domains\Blog\Actions\UnpublishBlogPostAction;
use App\Domains\Blog\Actions\UpdateBlogPostAction;
use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Repositories\BlogAuthorRepository;
use App\Domains\Blog\Repositories\BlogCategoryRepository;
use App\Domains\Blog\Repositories\BlogPostRepository;
use App\Domains\Blog\Requests\AdminBlogPostRules;
use App\Domains\Blog\Services\BlogPostImageSyncService;
use App\Domains\Blog\Support\BlogArticleImporter;
use App\Domains\Blog\Support\BlogPostFormInput;
use App\Http\Resources\Admin\Blog\BlogArticleImportResource;
use App\Http\Resources\Admin\Blog\BlogPostFormOptionsResource;
use App\Http\Resources\Admin\Blog\BlogPostFormResource;
use App\Http\Resources\Admin\Blog\BlogPostRowResource;
use App\Http\Resources\MutationResultResource;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Admin blog posts.
 *
 * 422 keys stay on `data.*`, matching the React form state.
 * Preview and "view on site" stay the existing public routes.
 */
final class AdminBlogPostController
{
    public function __construct(
        private readonly BlogPostRepository $posts,
        private readonly BlogCategoryRepository $categories,
        private readonly BlogAuthorRepository $authors,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', BlogPost::class);

        $validated = $request->validate(AdminBlogPostRules::list());

        $page = $this->posts->adminPage(
            search: trim((string) ($validated['search'] ?? '')),
            status: $validated['status'] ?? null,
            locale: $validated['locale'] ?? null,
            categoryId: filled($validated['category'] ?? null) ? EncryptedId::decode((string) $validated['category']) : null,
            page: (int) ($validated['page'] ?? 1),
        );

        return BlogPostRowResource::collection(collect($page->items()))
            ->additional([
                'meta' => NumberedPageMeta::withRange($page),
                'blog_url' => route('blog.index', ['locale' => 'en']),
                'options' => $this->options($request),
            ])
            ->response();
    }

    public function show(Request $request, string $post): JsonResponse
    {
        $record = $this->find($post);
        Gate::authorize('view', $record);

        $options = $this->options($request, $record);

        // EncryptedId is not deterministic: hand the form the id strings the options lists carry.
        $categoryKey = self::optionKey($options['categories'], $record->blog_category_id);
        $authorKey = self::optionKey($options['authors'], $record->blog_author_id);
        $relatedKeys = $record->relatedPosts
            ->map(fn (BlogPost $related): ?string => self::optionKey($options['related_posts'], $related->id))
            ->filter()->values()->all();

        return (new BlogPostFormResource($record, $categoryKey, $authorKey, $relatedKeys))
            ->additional(['options' => $options])
            ->response();
    }

    public function store(
        Request $request,
        CreateBlogPostAction $create,
        PublishBlogPostAction $publish,
        BlogPostImageSyncService $images,
    ): JsonResponse {
        Gate::authorize('create', BlogPost::class);

        $payload = $this->payload($request);
        $intent = (string) $request->input('intent', 'draft');

        try {
            $record = DB::transaction(function () use ($request, $payload, $intent, $create, $publish, $images): BlogPost {
                $post = $create->execute(BlogPostData::fromArray($payload), (int) Auth::id(), (string) $payload['uuid']);
                $images->sync($post, $this->featured($request, $payload), $this->inline($request, $payload));

                return $intent === 'publish'
                    ? $publish->execute($post->refresh(), (int) Auth::id())
                    : $post;
            });
        } catch (ValidationException $exception) {
            throw $this->prefixed($exception);
        }

        return MutationResultResource::created((int) $record->id);
    }

    public function update(
        Request $request,
        string $post,
        UpdateBlogPostAction $update,
        PublishBlogPostAction $publish,
        BlogPostImageSyncService $images,
    ): JsonResponse {
        $record = $this->find($post);
        Gate::authorize('update', $record);

        $payload = $this->payload($request, $record);
        $intent = (string) $request->input('intent', 'save');

        try {
            DB::transaction(function () use ($request, $record, $payload, $intent, $update, $publish, $images): BlogPost {
                $post = $update->execute($record, BlogPostData::fromArray($payload), (int) Auth::id());
                $images->sync($post, $this->featured($request, $payload), $this->inline($request, $payload));

                return $intent === 'publish'
                    ? $publish->execute($post->refresh(), (int) Auth::id())
                    : $post;
            });
        } catch (ValidationException $exception) {
            throw $this->prefixed($exception);
        }

        return MutationResultResource::updated();
    }

    public function unpublish(string $post, UnpublishBlogPostAction $action): JsonResponse
    {
        $record = $this->find($post);
        Gate::authorize('update', $record);

        $action->execute($record, (int) Auth::id());

        return MutationResultResource::updated();
    }

    /** Moves the post to the trash; POST …/restore brings it back as a draft. */
    public function destroy(string $post, DeleteBlogPostAction $action): JsonResponse
    {
        $record = $this->find($post);
        Gate::authorize('delete', $record);
        $action->execute($record);

        return MutationResultResource::deleted();
    }

    public function restore(string $post, RestoreBlogPostAction $action): JsonResponse
    {
        $record = $this->find($post);
        Gate::authorize('restore', $record);
        abort_unless($record->trashed(), 404);
        $action->execute($record, (int) Auth::id());

        return MutationResultResource::updated();
    }

    public function import(Request $request, BlogArticleImporter $importer): JsonResponse
    {
        Gate::authorize('create', BlogPost::class);

        $validated = $request->validate(AdminBlogPostRules::import());

        try {
            $result = $importer->parse($validated['markdown']);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['markdown' => $exception->getMessage()]);
        }

        return (new BlogArticleImportResource($result))->response();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request, ?BlogPost $record = null): array
    {
        $data = $request->validate(AdminBlogPostRules::form())['data'];
        $data['blog_category_id'] = EncryptedId::decode((string) $data['blog_category_id']);
        $data['blog_author_id'] = filled($data['blog_author_id'] ?? null) ? EncryptedId::decode((string) $data['blog_author_id']) : null;
        $data['related_post_ids'] = array_map(
            static fn (string $id): int => EncryptedId::decode($id),
            array_values($data['related_post_ids'] ?? []),
        );

        return BlogPostFormInput::normalize(
            $data,
            $record,
            (int) Auth::id(),
            (bool) config('blog.arabic_enabled'),
            $request->file('featured_image') instanceof UploadedFile,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{file: ?UploadedFile, alt: string, remove: bool, caption: ?string}
     */
    private function featured(Request $request, array $data): array
    {
        $file = $request->file('featured_image');

        return [
            'file' => $file instanceof UploadedFile ? $file : null,
            'alt' => trim((string) ($data['featured_alt'] ?? '')),
            'remove' => ! $file instanceof UploadedFile && empty($data['featured_existing']),
            'caption' => $data['featured_caption'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function inline(Request $request, array $data): array
    {
        return collect($data['inline_images'] ?? [])->map(function (array $item) use ($request): array {
            $uuid = (string) $item['uuid'];
            $file = $request->file('inline_files.'.$uuid);

            return [
                'id' => filled($item['id'] ?? null) ? EncryptedId::decode((string) $item['id']) : null,
                'uuid' => $uuid,
                'file' => $file instanceof UploadedFile ? $file : null,
                'alt' => trim((string) ($item['alt'] ?? '')),
                'caption' => $item['caption'] ?? null,
            ];
        })->values()->all();
    }

    private function prefixed(ValidationException $exception): ValidationException
    {
        $errors = [];
        foreach ($exception->errors() as $key => $messages) {
            $name = str_starts_with((string) $key, 'data.') ? (string) $key : 'data.'.$key;
            $errors[$name] = $messages;
        }

        return ValidationException::withMessages($errors);
    }

    private function find(string $post): BlogPost
    {
        return $this->posts->findForEditor(EncryptedId::decode($post));
    }

    /**
     * @return array<string, mixed>
     */
    private function options(Request $request, ?BlogPost $record = null): array
    {
        $categoryId = $record?->blog_category_id;
        $authorId = $record?->blog_author_id;

        return (new BlogPostFormOptionsResource(
            $this->categories->pickable($categoryId !== null ? (int) $categoryId : null),
            $this->authors->pickable($authorId !== null ? (int) $authorId : null),
            $this->posts->relatable((string) ($record->locale ?? 'en'), $record?->id !== null ? (int) $record->id : null),
        ))->resolve($request);
    }

    /**
     * The id string an options list carries for `$id` (EncryptedId is not deterministic, so the form must reuse it).
     *
     * @param  list<array{id: string}>  $options
     */
    private static function optionKey(array $options, int|string|null $id): ?string
    {
        if ($id === null) {
            return null;
        }
        foreach ($options as $option) {
            if (EncryptedId::tryDecode($option['id']) === (int) $id) {
                return $option['id'];
            }
        }

        return null;
    }
}
