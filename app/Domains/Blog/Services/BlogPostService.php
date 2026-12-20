<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Jobs\DeleteBlogImageObjectsJob;
use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogSlugRedirect;
use App\Domains\Blog\Repositories\BlogPostRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BlogPostService
{
    public function __construct(private readonly BlogPostRepository $posts) {}

    public function create(BlogPostData $data, int $actorId, ?string $uuid = null): BlogPost
    {
        $this->validate($data);

        return DB::transaction(function () use ($data, $actorId, $uuid): BlogPost {
            $post = $this->posts->create([
                ...$data->attributes(), 'uuid' => $uuid ?? (string) Str::uuid(),
                'status' => BlogPostStatus::Draft, 'created_by' => $actorId, 'updated_by' => $actorId,
            ]);
            $this->syncRelated($post, $data->relatedPostIds);

            return $post;
        });
    }

    public function update(BlogPost $post, BlogPostData $data, int $actorId): BlogPost
    {
        $this->validate($data);
        if ($data->slug === '' && $post->published_at !== null) {
            throw ValidationException::withMessages(['slug' => 'A published post needs a slug.']);
        }

        $attributes = [...$data->attributes(), 'updated_by' => $actorId];
        if ($post->status === BlogPostStatus::Published && $this->contentChanged($post, $attributes)) {
            $attributes['content_updated_at'] = now();
        }

        return DB::transaction(function () use ($post, $data, $attributes): BlogPost {
            $oldSlug = (string) $post->slug;
            $oldLocale = (string) $post->locale;
            $saved = $this->posts->update($post, $attributes);
            $this->recordSlugChange($saved, $oldSlug, $oldLocale);
            $this->syncRelated($saved, $data->relatedPostIds);

            return $saved;
        });
    }

    public function publish(BlogPost $post, int $actorId): BlogPost
    {
        if (trim($post->title) === '') {
            throw ValidationException::withMessages(['title' => 'Add a title before publishing.']);
        }
        if (trim($post->body) === '') {
            throw ValidationException::withMessages(['body' => 'Add the article body before publishing.']);
        }
        if ($post->blog_category_id === null) {
            throw ValidationException::withMessages(['blog_category_id' => 'Choose a category before publishing.']);
        }
        $featured = $post->featuredImage()->first();
        if ($featured === null || trim((string) $featured->alt) === '') {
            throw ValidationException::withMessages(['featured_image' => 'Add a featured image with alt text before publishing.']);
        }

        return $this->posts->update($post, [
            'status' => BlogPostStatus::Published,
            'published_at' => $post->published_at ?? now(),
            'updated_by' => $actorId,
        ]);
    }

    public function unpublish(BlogPost $post, int $actorId): BlogPost
    {
        return $this->posts->update($post, ['status' => BlogPostStatus::Draft, 'updated_by' => $actorId]);
    }

    /** Moves the post to the trash. Its images, slug and redirects stay, so restore() brings it all back. */
    public function delete(BlogPost $post): void
    {
        $this->posts->delete($post);
    }

    /** A restored post comes back as a draft: it may be stale, so it is published again on purpose. */
    public function restore(BlogPost $post, int $actorId): BlogPost
    {
        return DB::transaction(function () use ($post, $actorId): BlogPost {
            $post->restore();

            return $this->posts->update($post, ['status' => BlogPostStatus::Draft, 'updated_by' => $actorId]);
        });
    }

    /** Removes the post, its redirects and its image files for good. */
    public function forceDelete(BlogPost $post): void
    {
        DB::transaction(function () use ($post): void {
            $postPrefix = 'blog/'.$post->uuid;
            $post->forceDelete();
            DB::afterCommit(fn () => DeleteBlogImageObjectsJob::dispatch([$postPrefix]));
        });
    }

    private function validate(BlogPostData $data): void
    {
        if (! in_array($data->locale, ['en', 'ar'], true)) {
            throw ValidationException::withMessages(['locale' => 'Locale must be English or Arabic.']);
        }
        if (! in_array($data->robots, ['index,follow', 'noindex,follow'], true)) {
            throw ValidationException::withMessages(['robots' => 'Select a supported robots directive.']);
        }
        if ($data->blogAuthorId !== null && ! BlogAuthor::query()->whereKey($data->blogAuthorId)->exists()) {
            throw ValidationException::withMessages(['blog_author_id' => 'Choose an existing author.']);
        }
        if ($data->reviewedAt !== null && $data->reviewerName === null) {
            throw ValidationException::withMessages(['reviewer_name' => 'Add the reviewer who reviewed the post on this date.']);
        }
    }

    /**
     * A published post whose slug (or language) changed keeps its old URL as a 301: the old slug is recorded,
     * and a redirect that pointed at the new slug is dropped (the post lives there again).
     */
    private function recordSlugChange(BlogPost $post, string $oldSlug, string $oldLocale): void
    {
        BlogSlugRedirect::query()->where('locale', $post->locale)->where('old_slug', $post->slug)->delete();

        if ($post->published_at === null || $oldSlug === '' || ($oldSlug === $post->slug && $oldLocale === $post->locale)) {
            return;
        }

        BlogSlugRedirect::query()->updateOrCreate(
            ['locale' => $oldLocale, 'old_slug' => $oldSlug],
            ['blog_post_id' => $post->id],
        );
    }

    /** @param list<int> $ids */
    private function syncRelated(BlogPost $post, array $ids): void
    {
        $ids = array_values(array_filter($ids, fn (int $id): bool => $id !== (int) $post->id));
        $known = BlogPost::query()->whereKey($ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $order = 0;
        $sync = [];
        foreach ($ids as $id) {
            if (in_array($id, $known, true)) {
                $sync[$id] = ['sort_order' => $order++];
            }
        }

        $post->relatedPosts()->sync($sync);
    }

    /** @param array<string,mixed> $attributes */
    private function contentChanged(BlogPost $post, array $attributes): bool
    {
        foreach (['title', 'tldr', 'body', 'faqs'] as $field) {
            if ($post->getAttribute($field) != ($attributes[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
