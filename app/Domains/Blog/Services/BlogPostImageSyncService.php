<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Jobs\DeleteBlogImageObjectsJob;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Applies what the post form collected about images. Uploaded files are held in temporary
 * storage until the post is saved, then pass through BlogImageService (the only write path).
 */
final class BlogPostImageSyncService
{
    public function __construct(private readonly BlogImageService $images) {}

    /**
     * @param  array{file:?UploadedFile,alt:string,remove:bool,caption?:?string}  $featured
     * @param  list<array{id:?int,uuid:?string,file:?UploadedFile,alt:string,caption?:?string}>  $inline
     */
    public function sync(BlogPost $post, array $featured, array $inline): void
    {
        $createdPrefixes = [];

        try {
            $this->syncFeatured($post, $featured, $createdPrefixes);
            $this->syncInline($post, $inline, $createdPrefixes);
        } catch (Throwable $exception) {
            if ($createdPrefixes !== []) {
                DeleteBlogImageObjectsJob::dispatch($createdPrefixes);
            }

            throw $exception;
        }
    }

    /**
     * @param  array{file:?UploadedFile,alt:string,remove:bool}  $featured
     * @param  list<string>  $created
     */
    private function syncFeatured(BlogPost $post, array $featured, array &$created): void
    {
        $existing = $post->featuredImage()->first();

        if ($featured['file'] instanceof UploadedFile) {
            $image = $this->images->upload($post, $featured['file'], BlogImageRole::Featured, $featured['alt']);
            $created[] = $image->storage_prefix;
            $this->caption($image, $featured['caption'] ?? null);

            return;
        }
        if ($existing === null) {
            return;
        }
        if ($featured['remove']) {
            $this->images->delete($existing);

            return;
        }
        if (trim($featured['alt']) !== '' && $featured['alt'] !== $existing->alt) {
            $this->images->updateAlt($existing, $featured['alt']);
        }
        $this->caption($existing, $featured['caption'] ?? null);
    }

    /** Captions are optional plain text under the picture; blank clears it. */
    private function caption(BlogPostImage $image, ?string $caption): void
    {
        $caption = filled($caption) ? mb_substr(trim((string) $caption), 0, 255) : null;
        if ($caption !== $image->caption) {
            $image->forceFill(['caption' => $caption])->save();
        }
    }

    /**
     * @param  list<array{id:?int,uuid:?string,file:?UploadedFile,alt:string}>  $inline
     * @param  list<string>  $created
     */
    private function syncInline(BlogPost $post, array $inline, array &$created): void
    {
        $existing = $post->images()->where('role', BlogImageRole::Inline->value)->get()->keyBy('id');
        $keptIds = collect($inline)->pluck('id')->filter()->map(fn ($id): int => (int) $id)->all();

        /** @var BlogPostImage $image */
        foreach ($existing as $image) {
            if (! in_array($image->id, $keptIds, true)) {
                $this->images->delete($image);
            }
        }

        foreach ($inline as $item) {
            $id = $item['id'] !== null ? (int) $item['id'] : null;
            if ($id !== null && $existing->has($id)) {
                $image = $existing->get($id);
                if (trim($item['alt']) !== '' && $item['alt'] !== $image->alt) {
                    $this->images->updateAlt($image, $item['alt']);
                }
                $this->caption($image, $item['caption'] ?? null);

                continue;
            }
            if ($item['file'] instanceof UploadedFile) {
                $image = $this->images->upload($post, $item['file'], BlogImageRole::Inline, $item['alt'], $item['uuid']);
                $created[] = $image->storage_prefix;
                $this->caption($image, $item['caption'] ?? null);
            }
        }
    }
}
