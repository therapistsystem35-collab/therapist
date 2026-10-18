<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Jobs\DeleteBlogImageObjectsJob;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Repositories\Contracts\IBlogPostRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BlogPostService
{
    public function __construct(private readonly IBlogPostRepository $posts) {}

    public function create(BlogPostData $data, int $actorId, ?string $uuid = null): BlogPost
    {
        $this->validate($data);

        return $this->posts->create([
            ...$data->attributes(), 'uuid' => $uuid ?? (string) Str::uuid(),
            'status' => BlogPostStatus::Draft, 'created_by' => $actorId, 'updated_by' => $actorId,
        ]);
    }

    public function update(BlogPost $post, BlogPostData $data, int $actorId): BlogPost
    {
        $this->validate($data);
        if ($post->published_at !== null && $data->slug !== $post->slug) {
            throw ValidationException::withMessages(['slug' => 'The slug cannot be changed after a post has been published.']);
        }

        $attributes = [...$data->attributes(), 'updated_by' => $actorId];
        if ($post->status === BlogPostStatus::Published && $this->contentChanged($post, $attributes)) {
            $attributes['content_updated_at'] = now();
        }

        return $this->posts->update($post, $attributes);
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

    public function delete(BlogPost $post): void
    {
        DB::transaction(function () use ($post): void {
            $postPrefix = 'blog/'.$post->uuid;
            $this->posts->delete($post);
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
    }

    /** @param array<string,mixed> $attributes */
    private function contentChanged(BlogPost $post, array $attributes): bool
    {
        foreach (['title', 'summary', 'body', 'faqs'] as $field) {
            if ($post->getAttribute($field) != ($attributes[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
