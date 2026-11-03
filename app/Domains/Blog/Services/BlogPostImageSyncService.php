<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Jobs\DeleteBlogImageObjectsJob;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Applies what the post form collected about images. Uploaded files are held in temporary
 * storage until the post is saved, then pass through BlogImageService (the only write path).
 */
final class BlogPostImageSyncService
{
    public function __construct(private readonly BlogImageService $images) {}

    /**
     * @param  array{file:?UploadedFile,alt:string,remove:bool}  $featured
     * @param  list<array{id:?int,uuid:?string,file:?UploadedFile,alt:string}>  $inline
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
            $created[] = $this->images->upload($post, $featured['file'], BlogImageRole::Featured, $featured['alt'])->storage_prefix;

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

                continue;
            }
            if ($item['file'] instanceof UploadedFile) {
                $created[] = $this->images->upload($post, $item['file'], BlogImageRole::Inline, $item['alt'], $item['uuid'])->storage_prefix;
            }
        }
    }

    public function runInTransaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }
}
