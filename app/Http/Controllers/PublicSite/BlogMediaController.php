<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPostImage;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BlogMediaController extends Controller
{
    public function __invoke(Request $request, string $postUuid, string $imageUuid, string $variant): StreamedResponse
    {
        $image = BlogPostImage::query()
            ->with('post:id,uuid,status')
            ->where('uuid', $imageUuid)
            ->whereHas('post', fn ($query) => $query->where('uuid', $postUuid))
            ->firstOrFail();

        $isPublished = $image->post->status === BlogPostStatus::Published;
        $mayPreview = $request->user()?->isAdmin() === true;
        abort_unless($isPublished || $mayPreview, 404);

        $expectedPrefix = "blog/{$image->post->uuid}/{$image->uuid}";
        abort_unless(hash_equals($expectedPrefix, $image->storage_prefix), 404);

        $key = $image->storage_prefix.'/'.$variant.'.webp';
        $disk = Storage::disk((string) config('filesystems.blog_disk', 'r2'));
        abort_unless($disk->exists($key), 404);

        $etag = '"'.hash('sha256', implode('|', [
            $image->uuid,
            $variant,
            (string) $image->byte_size,
            (string) $image->updated_at?->getTimestamp(),
        ])).'"';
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
