<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Jobs\DeleteBlogImageObjectsJob;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

final class BlogImageService
{
    public const int MAX_BYTES = 8 * 1024 * 1024;

    public const int MAX_DIMENSION = 6000;

    public const int MAX_ALT = 125;

    public function upload(BlogPost $post, UploadedFile $file, BlogImageRole $role, string $alt, ?string $imageUuid = null): BlogPostImage
    {
        $alt = $this->normalizeAlt($alt);
        if (($file->getSize() ?: 0) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'The image must not exceed 8 MB.']);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages(['file' => 'Only real JPEG, PNG, or WebP images are allowed.']);
        }

        $manager = new ImageManager(new Driver);
        try {
            $source = $manager->read($file->getRealPath())->orient();
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'The uploaded file is not a valid image.']);
        }
        if ($source->width() > self::MAX_DIMENSION || $source->height() > self::MAX_DIMENSION) {
            throw ValidationException::withMessages(['file' => 'Image dimensions must not exceed 6000 pixels.']);
        }

        $imageUuid ??= (string) Str::uuid();
        $prefix = "blog/{$post->uuid}/{$imageUuid}";
        $written = [];
        $bytes = 0;

        try {
            foreach (['hero' => 1600, 'card' => 800] as $variant => $width) {
                $encoded = $source->scaleDown(width: $width)->toWebp(quality: 82)->toString();
                $key = "{$prefix}/{$variant}.webp";
                Storage::disk($this->disk())->put($key, $encoded);
                $written[] = $key;
                $bytes += strlen($encoded);
            }

            return DB::transaction(function () use ($post, $role, $imageUuid, $prefix, $source, $alt, $bytes): BlogPostImage {
                $oldPrefix = null;
                if ($role === BlogImageRole::Featured) {
                    $old = $post->featuredImage()->lockForUpdate()->first();
                    $oldPrefix = $old?->storage_prefix;
                    $old?->delete();
                }

                $image = $post->images()->create([
                    'uuid' => $imageUuid, 'role' => $role, 'storage_prefix' => $prefix,
                    'width' => $source->width(), 'height' => $source->height(), 'alt' => $alt, 'byte_size' => $bytes,
                ]);

                if ($oldPrefix !== null) {
                    DB::afterCommit(fn () => DeleteBlogImageObjectsJob::dispatch([$oldPrefix]));
                }

                return $image;
            });
        } catch (Throwable $exception) {
            Storage::disk($this->disk())->delete($written);
            throw $exception;
        }
    }

    public function updateAlt(BlogPostImage $image, string $alt): BlogPostImage
    {
        $image->forceFill(['alt' => $this->normalizeAlt($alt)])->save();

        return $image;
    }

    private function normalizeAlt(string $alt): string
    {
        $alt = trim($alt);
        if ($alt === '') {
            throw ValidationException::withMessages(['alt' => 'Alt text is required.']);
        }
        if (mb_strlen($alt) > self::MAX_ALT) {
            throw ValidationException::withMessages(['alt' => 'Alt text must be '.self::MAX_ALT.' characters or fewer.']);
        }

        return $alt;
    }

    public function delete(BlogPostImage $image): void
    {
        DB::transaction(function () use ($image): void {
            $prefix = $image->storage_prefix;
            $image->deleteOrFail();
            DB::afterCommit(fn () => DeleteBlogImageObjectsJob::dispatch([$prefix]));
        });
    }

    public function disk(): string
    {
        return (string) config('filesystems.blog_disk', 'r2');
    }
}
