<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Services\BlogAuthorPhotoService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** An author's photo (BlogAuthorPhotoService). The `?v=` the URL carries changes with every new photo, so it caches for a year. */
final class BlogAuthorPhotoController extends Controller
{
    public function __invoke(Request $request, string $authorUuid, BlogAuthorPhotoService $photos): StreamedResponse
    {
        $author = BlogAuthor::query()->where('uuid', $authorUuid)->firstOrFail();
        abort_if(blank($author->photo_path), 404);
        abort_unless($author->is_active || $request->user()?->isAdmin() === true, 404);

        $key = BlogAuthorPhotoService::key($author);
        abort_unless(hash_equals($key, (string) $author->photo_path), 404);
        $disk = Storage::disk($photos->disk());
        abort_unless($disk->exists($key), 404);

        $etag = '"'.hash('sha256', $author->uuid.'|'.(string) $author->updated_at?->getTimestamp()).'"';
        $headers = [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->headers->get('If-None-Match') === $etag) {
            return response()->stream(static fn () => null, 304, $headers);
        }

        return response()->stream(function () use ($disk, $key): void {
            $stream = $disk->readStream($key);
            abort_unless(is_resource($stream), 404);
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers);
    }
}
