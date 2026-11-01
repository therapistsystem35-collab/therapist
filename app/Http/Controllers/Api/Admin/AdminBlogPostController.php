<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Actions\CreateBlogPostAction;
use App\Domains\Blog\Actions\DeleteBlogPostAction;
use App\Domains\Blog\Actions\PublishBlogPostAction;
use App\Domains\Blog\Actions\UnpublishBlogPostAction;
use App\Domains\Blog\Actions\UpdateBlogPostAction;
use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\BlogPostImageSyncService;
use App\Domains\Blog\Support\BlogArticleImporter;
use App\Domains\Blog\Support\BlogPostDefaults;
use App\Domains\Blog\Support\BlogPublishChecklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin blog posts (Filament BlogPostResource).
 *
 * 422 keys stay on `data.*`, matching the Filament form state.
 * Preview and "view on site" stay the existing public routes.
 */
final class AdminBlogPostController
{
    public function index(Request $request, BlogContentRenderer $renderer): JsonResponse
    {
        Gate::authorize('viewAny', BlogPost::class);

        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'status' => ['sometimes', 'nullable', 'in:draft,published'],
            'locale' => ['sometimes', 'nullable', 'in:en,ar'],
            'category' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = BlogPost::query()->with(['featuredImage', 'category'])->orderByDesc('updated_at');
        $search = trim((string) ($validated['search'] ?? ''));
        if ($search !== '') {
            $query->where('title', 'ilike', '%'.addcslashes($search, '%_\\').'%');
        }
        if (filled($validated['status'] ?? null)) {
            $query->where('status', $validated['status']);
        }
        if (filled($validated['locale'] ?? null)) {
            $query->where('locale', $validated['locale']);
        }
        if (filled($validated['category'] ?? null)) {
            $query->where('blog_category_id', EncryptedId::decode((string) $validated['category']));
        }

        $page = $query->paginate(perPage: 10, page: (int) ($validated['page'] ?? 1));

        return response()->json([
            'data' => collect($page->items())->map(fn (BlogPost $post): array => $this->row($post, $renderer))->values()->all(),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'blog_url' => route('blog.index', ['locale' => 'en']),
            ],
            'options' => $this->options(),
        ]);
    }

    public function show(string $post, BlogContentRenderer $renderer): JsonResponse
    {
        $record = $this->find($post);
        Gate::authorize('view', $record);

        return response()->json([
            'data' => $this->formState($record, $renderer),
            'options' => $this->options($record),
        ]);
    }

    public function store(
        Request $request,
        CreateBlogPostAction $create,
        PublishBlogPostAction $publish,
        BlogPostImageSyncService $images,
        BlogContentRenderer $renderer,
    ): JsonResponse {
        Gate::authorize('create', BlogPost::class);

        $payload = $this->payload($request);
        $intent = (string) $request->input('intent', 'draft');
        if (! in_array($intent, ['draft', 'publish'], true)) {
            $intent = 'draft';
        }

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

        return response()->json([
            'title' => $intent === 'publish' ? 'Post published' : 'Draft saved',
            'data' => $this->formState($record->refresh(), $renderer),
        ], 201);
    }

    public function update(
        Request $request,
        string $post,
        UpdateBlogPostAction $update,
        PublishBlogPostAction $publish,
        BlogPostImageSyncService $images,
        BlogContentRenderer $renderer,
    ): JsonResponse {
        $record = $this->find($post);
        Gate::authorize('update', $record);

        $payload = $this->payload($request, $record);
        $intent = (string) $request->input('intent', 'save');

        try {
            $saved = DB::transaction(function () use ($request, $record, $payload, $intent, $update, $publish, $images): BlogPost {
                $post = $update->execute($record, BlogPostData::fromArray($payload), (int) Auth::id());
                $images->sync($post, $this->featured($request, $payload), $this->inline($request, $payload));

                if ($intent === 'publish') {
                    return $publish->execute($post->refresh(), (int) Auth::id());
                }

                return $post;
            });
        } catch (ValidationException $exception) {
            throw $this->prefixed($exception);
        }

        $title = $intent === 'publish'
            ? 'Post published'
            : ($saved->status === BlogPostStatus::Published ? 'Post updated' : 'Draft saved');

        return response()->json([
            'title' => $title,
            'data' => $this->formState($saved->refresh(), $renderer),
        ]);
    }

    public function unpublish(string $post, UnpublishBlogPostAction $action, BlogContentRenderer $renderer): JsonResponse
    {
        $record = $this->find($post);
        Gate::authorize('update', $record);

        $saved = $action->execute($record, (int) Auth::id());

        return response()->json([
            'title' => 'Post returned to draft',
            'data' => $this->formState($saved->refresh(), $renderer),
        ]);
    }

    public function destroy(string $post, DeleteBlogPostAction $action): JsonResponse
    {
        $record = $this->find($post);
        Gate::authorize('delete', $record);
        $action->execute($record);

        return response()->json(['title' => 'Post deleted']);
    }

    public function import(Request $request, BlogArticleImporter $importer): JsonResponse
    {
        Gate::authorize('create', BlogPost::class);

        $validated = $request->validate([
            'markdown' => ['required', 'string', 'max:204800'],
        ]);

        try {
            $result = $importer->parse($validated['markdown']);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['markdown' => $exception->getMessage()]);
        }

        if (isset($result['values']['blog_category_id'])) {
            $result['values']['blog_category_id'] = EncryptedId::encode((int) $result['values']['blog_category_id']);
        }

        return response()->json([
            'title' => 'Article added to the form',
            'data' => $result,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request, ?BlogPost $record = null): array
    {
        $validated = $request->validate([
            'data.title' => ['required', 'string', 'max:255'],
            'data.body' => ['required', 'string'],
            'data.blog_category_id' => ['required', 'string', 'max:2048'],
            'data.slug' => ['nullable', 'string', 'max:200', 'alpha_dash'],
            'data.excerpt' => ['nullable', 'string'],
            'data.summary' => ['nullable', 'string'],
            'data.faqs' => ['nullable', 'array'],
            'data.faqs.*.question' => ['required', 'string', 'max:255'],
            'data.faqs.*.answer' => ['required', 'string'],
            'data.locale' => ['nullable', 'in:en,ar'],
            'data.meta_title' => ['nullable', 'string', 'max:60'],
            'data.meta_description' => ['nullable', 'string', 'max:320'],
            'data.hide_from_search' => ['sometimes', 'boolean'],
            'data.reviewer_name' => ['nullable', 'string', 'max:255'],
            'data.reviewer_credentials' => ['nullable', 'string', 'max:255'],
            'data.uuid' => ['nullable', 'uuid'],
            'data.translation_group_id' => ['nullable', 'uuid'],
            'data.featured_alt' => ['nullable', 'string', 'max:125'],
            'data.featured_existing' => ['sometimes', 'boolean'],
            'data.inline_images' => ['nullable', 'array'],
            'data.inline_images.*.id' => ['nullable', 'string', 'max:2048'],
            'data.inline_images.*.uuid' => ['required', 'uuid'],
            'data.inline_images.*.alt' => ['required', 'string', 'max:125'],
        ]);

        $data = $validated['data'];
        $data['blog_category_id'] = EncryptedId::decode((string) $data['blog_category_id']);
        if ($record === null || ! config('blog.arabic_enabled')) {
            $data['locale'] = $record instanceof BlogPost && ! config('blog.arabic_enabled') ? $record->locale : (string) ($data['locale'] ?? 'en');
        }
        $data['author_id'] = $record instanceof BlogPost ? $record->author_id : (int) Auth::id();
        $data['uuid'] = filled($data['uuid'] ?? null) ? (string) $data['uuid'] : (string) ($record->uuid ?? Str::uuid());
        $data['translation_group_id'] = filled($data['translation_group_id'] ?? null)
            ? (string) $data['translation_group_id']
            : (string) ($record->translation_group_id ?? Str::uuid());
        $data = BlogPostDefaults::apply($data, $record?->getKey(), $record?->published_at !== null);
        $data['slug'] = (string) ($data['slug'] ?? '');
        $data['excerpt'] = (string) ($data['excerpt'] ?? '');
        $data['summary'] = (string) ($data['summary'] ?? '');
        $data['robots'] = ! empty($data['hide_from_search']) ? 'noindex,follow' : 'index,follow';

        $file = $request->file('featured_image');
        if ($file instanceof UploadedFile && trim((string) ($data['featured_alt'] ?? '')) === '') {
            throw ValidationException::withMessages(['data.featured_alt' => 'Add alt text for the featured image.']);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{file: ?UploadedFile, alt: string, remove: bool}
     */
    private function featured(Request $request, array $data): array
    {
        $file = $request->file('featured_image');

        return [
            'file' => $file instanceof UploadedFile ? $file : null,
            'alt' => trim((string) ($data['featured_alt'] ?? '')),
            'remove' => ! $file instanceof UploadedFile && empty($data['featured_existing']),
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
        return BlogPost::query()->with(['featuredImage', 'category', 'images'])->findOrFail(EncryptedId::decode($post));
    }

    /**
     * @return array<string, mixed>
     */
    private function options(?BlogPost $record = null): array
    {
        $categories = BlogCategory::query()
            ->where(fn ($query) => $query->where('is_active', true)
                ->when($record?->blog_category_id, fn ($builder, int $id) => $builder->orWhere('id', $id)))
            ->orderBy('sort_order')->orderBy('name_en')->get();

        return [
            'arabic_enabled' => (bool) config('blog.arabic_enabled'),
            'categories' => $categories->map(fn (BlogCategory $category): array => [
                'id' => EncryptedId::encode((int) $category->id),
                'name' => (string) $category->name_en,
            ])->values()->all(),
            'checklist' => collect(BlogPublishChecklist::items())
                ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
            'host' => (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'theralink.cloud'),
            'media_template' => route('blog.media', ['postUuid' => 'POST_UUID', 'imageUuid' => 'IMAGE_UUID', 'variant' => 'hero']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(BlogPost $post, BlogContentRenderer $renderer): array
    {
        $featured = $post->featuredImage;
        $published = $post->status === BlogPostStatus::Published;

        return [
            'id' => EncryptedId::encode((int) $post->id),
            'title' => (string) $post->title,
            'locale' => strtoupper((string) $post->locale),
            'category' => $post->category?->name_en ?? 'Uncategorized',
            'status' => $published ? 'Published' : 'Draft',
            'published_at' => $post->published_at?->timezone('Asia/Beirut')->format('M j, Y'),
            'updated_at' => $post->updated_at?->diffForHumans(),
            'updated_exact' => $post->updated_at?->timezone('Asia/Beirut')->format('M j, Y H:i'),
            'thumbnail' => $featured !== null ? $renderer->imageUrl($featured->setRelation('post', $post), 'card') : null,
            'view_url' => $published ? route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]) : null,
            'preview_url' => route('blog.preview.open', ['post' => $post->uuid]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formState(BlogPost $post, BlogContentRenderer $renderer): array
    {
        $post->loadMissing(['featuredImage', 'images']);
        $featured = $post->featuredImage;
        $published = $post->status === BlogPostStatus::Published;

        return [
            'id' => EncryptedId::encode((int) $post->id),
            'uuid' => (string) $post->uuid,
            'translation_group_id' => (string) $post->translation_group_id,
            'locale' => (string) $post->locale,
            'blog_category_id' => $post->blog_category_id !== null ? EncryptedId::encode((int) $post->blog_category_id) : null,
            'title' => (string) $post->title,
            'slug' => (string) $post->slug,
            'slug_locked' => $post->published_at !== null,
            'excerpt' => (string) $post->excerpt,
            'summary' => (string) $post->summary,
            'body' => (string) $post->body,
            'faqs' => array_values($post->faqs ?? []),
            'reviewer_name' => $post->reviewer_name,
            'reviewer_credentials' => $post->reviewer_credentials,
            'meta_title' => $post->meta_title,
            'meta_description' => $post->meta_description,
            'hide_from_search' => $post->robots === 'noindex,follow',
            'status' => $published ? 'Published' : 'Draft',
            'published_at' => $post->published_at?->timezone('Asia/Beirut')->format('M j, Y · H:i'),
            'content_updated_at' => $post->content_updated_at?->timezone('Asia/Beirut')->format('M j, Y · H:i'),
            'featured_existing' => $featured !== null,
            'featured_alt' => (string) ($featured->alt ?? ''),
            'featured_url' => $featured !== null ? $renderer->imageUrl($featured->setRelation('post', $post), 'card') : null,
            'inline_images' => $post->images->filter(fn ($image): bool => $image->role === BlogImageRole::Inline)->sortBy('id')->values()->map(fn ($image): array => [
                'id' => EncryptedId::encode((int) $image->id),
                'uuid' => (string) $image->uuid,
                'alt' => (string) $image->alt,
                'preview' => $renderer->imageUrl($image->setRelation('post', $post), 'card'),
            ])->all(),
            'view_url' => $published ? route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]) : null,
            'preview_url' => route('blog.preview.open', ['post' => $post->uuid]),
        ];
    }
}
