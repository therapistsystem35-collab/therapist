<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Models\BlogAuthor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * An author's photo: one 400×400 WebP (centre-cropped square) at blog/authors/{uuid}/photo.webp on the blog disk,
 * served by BlogAuthorPhotoController. The same checks as BlogImageService: real JPEG/PNG/WebP, 8 MB, 6000 px.
 */
final class BlogAuthorPhotoService
{
    public const int SIZE = 400;

    public function store(BlogAuthor $author, UploadedFile $file): string
    {
        if (($file->getSize() ?: 0) > BlogImageService::MAX_BYTES) {
            throw ValidationException::withMessages(['photo' => 'The photo must not exceed 8 MB.']);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages(['photo' => 'Only real JPEG, PNG, or WebP images are allowed.']);
        }

        try {
            $image = (new ImageManager(new Driver))->read($file->getRealPath())->orient();
        } catch (Throwable) {
            throw ValidationException::withMessages(['photo' => 'The uploaded file is not a valid image.']);
        }
        if ($image->width() > BlogImageService::MAX_DIMENSION || $image->height() > BlogImageService::MAX_DIMENSION) {
            throw ValidationException::withMessages(['photo' => 'Image dimensions must not exceed 6000 pixels.']);
        }

        $key = self::key($author);
        Storage::disk($this->disk())->put($key, $image->cover(self::SIZE, self::SIZE)->toWebp(quality: 85)->toString());

        return $key;
    }

    public function delete(BlogAuthor $author): void
    {
        if (filled($author->photo_path)) {
            Storage::disk($this->disk())->delete((string) $author->photo_path);
        }
    }

    public static function key(BlogAuthor $author): string
    {
        return "blog/authors/{$author->uuid}/photo.webp";
    }

    public function disk(): string
    {
        return (string) config('filesystems.blog_disk', 'r2');
    }
}
