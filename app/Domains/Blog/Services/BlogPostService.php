<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\DTO\BlogPostData;
use App\Domains\Blog\DTO\BlogPostTextData;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Jobs\DeleteBlogImageObjectsJob;
use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostTranslation;
use App\Domains\Blog\Models\BlogSlugRedirect;
use App\Domains\Blog\Repositories\BlogPostRepository;
use App\Domains\Blog\Support\BlogSlug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BlogPostService
{
    public function __construct(private readonly BlogPostRepository $posts) {}

    public function create(BlogPostData $data, int $actorId, ?string $uuid = null): BlogPost
    {
        $this->validate($data, null);

        return DB::transaction(function () use ($data, $actorId, $uuid): BlogPost {
            $post = $this->posts->create([
                ...$data->attributes(), 'uuid' => $uuid ?? (string) Str::uuid(),
                'status' => BlogPostStatus::Draft, 'created_by' => $actorId, 'updated_by' => $actorId,
            ]);
            foreach ($data->translations as $text) {
                $post->translations()->create($text->attributes());
            }
            $this->syncRelated($post, $data->relatedPostIds);

            return $post->load('translations');
        });
    }

    public function update(BlogPost $post, BlogPostData $data, int $actorId): BlogPost
    {
        $this->validate($data, $post);
        $post->loadMissing('translations');
        foreach ($data->translations as $locale => $text) {
            if ($text->slug === '' && $post->published_at !== null && $post->translationIn($locale) !== null) {
                throw ValidationException::withMessages(["translations.{$locale}.slug" => 'A published post needs a slug.']);
            }
        }

        $attributes = [...$data->attributes(), 'updated_by' => $actorId];
        if ($post->status === BlogPostStatus::Published && $this->contentChanged($post, $data)) {
            $attributes['content_updated_at'] = now();
        }

        return DB::transaction(function () use ($post, $data, $attributes): BlogPost {
            $this->syncTranslations($post, $data->translations);
            $saved = $this->posts->update($post, $attributes);
            $this->syncRelated($saved, $data->relatedPostIds);

            return $saved->load('translations');
        });
    }

    public function publish(BlogPost $post, int $actorId): BlogPost
    {
        $post->loadMissing('translations');
        $written = $post->translations->first(fn (BlogPostTranslation $text): bool => trim($text->title) !== '' && trim($text->body) !== '');
        if ($written === null) {
            throw ValidationException::withMessages(['translations' => 'Write the title and body in at least one language before publishing.']);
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

    /** Moves the post to the trash. Its images, slugs and redirects stay, so restore() brings it all back. */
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

    /** Removes the post, its translations, redirects and image files for good. */
    public function forceDelete(BlogPost $post): void
    {
        DB::transaction(function () use ($post): void {
            $postPrefix = 'blog/'.$post->uuid;
            $post->forceDelete();
            DB::afterCommit(fn () => DeleteBlogImageObjectsJob::dispatch([$postPrefix]));
        });
    }

    private function validate(BlogPostData $data, ?BlogPost $post): void
    {
        if ($data->translations === []) {
            throw ValidationException::withMessages(['translations' => 'Write the title and body in at least one language.']);
        }
        foreach ($data->translations as $locale => $text) {
            if ($text->slug !== '' && BlogSlug::taken($text->slug, $locale, $post?->id)) {
                throw ValidationException::withMessages(["translations.{$locale}.slug" => 'Another post already uses this slug in this language.']);
            }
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
     * Saves each written language and removes the ones the editor cleared. A published language whose slug changed
     * (or that was removed) keeps its old URL as a 301 to the post, so its rankings move with it.
     *
     * @param  array<string, BlogPostTextData>  $texts
     */
    private function syncTranslations(BlogPost $post, array $texts): void
    {
        foreach ($post->translations as $existing) {
            if (! isset($texts[$existing->locale])) {
                $this->keepOldSlug($post, $existing->locale, $existing->slug);
                $existing->delete();
            }
        }

        foreach ($texts as $locale => $text) {
            $existing = $post->translationIn($locale);
            $oldSlug = $existing !== null ? $existing->slug : '';
            if ($existing !== null) {
                $existing->fill($text->attributes())->save();
            } else {
                $post->translations()->create($text->attributes());
            }

            // The language lives at its new slug again: an old redirect from that slug would loop.
            BlogSlugRedirect::query()->where('locale', $locale)->where('old_slug', $text->slug)->delete();
            if ($oldSlug !== $text->slug) {
                $this->keepOldSlug($post, $locale, $oldSlug);
            }
        }

        $post->unsetRelation('translations');
    }

    private function keepOldSlug(BlogPost $post, string $locale, string $oldSlug): void
    {
        if ($post->published_at === null || $oldSlug === '') {
            return;
        }

        BlogSlugRedirect::query()->updateOrCreate(
            ['locale' => $locale, 'old_slug' => $oldSlug],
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

    /** A language added or removed, or a reader-visible text changed in one. */
    private function contentChanged(BlogPost $post, BlogPostData $data): bool
    {
        if ($post->languages() !== array_keys($data->translations)) {
            return true;
        }

        foreach ($data->translations as $locale => $text) {
            $existing = $post->translationIn($locale);
            $new = $text->attributes();
            foreach (['title', 'tldr', 'body', 'faqs'] as $field) {
                if ($existing?->getAttribute($field) != $new[$field]) {
                    return true;
                }
            }
        }

        return false;
    }
}
