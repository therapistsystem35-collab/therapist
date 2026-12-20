<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Blog;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the admin blog post list. The post must have featuredImage and category loaded.
 *
 * @mixin BlogPost
 */
final class BlogPostRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BlogPost $post */
        $post = $this->resource;
        $featured = $post->featuredImage;
        $trashed = $post->trashed();
        $published = $post->status === BlogPostStatus::Published && ! $trashed;

        return [
            'id' => EncryptedId::encode((int) $post->id),
            'title' => (string) $post->title,
            'locale' => strtoupper((string) $post->locale),
            'category' => $post->category?->name_en ?? 'Uncategorized',
            'status' => $published ? 'Published' : 'Draft',
            'trashed' => $trashed,
            'published_at' => $post->published_at?->format(DisplayDate::FORMAT),
            'updated_at' => $post->updated_at?->diffForHumans(),
            'updated_exact' => $post->updated_at?->format('M j, Y H:i'),
            'thumbnail' => $featured !== null ? app(BlogContentRenderer::class)->imageUrl($featured->setRelation('post', $post), 'card') : null,
            'view_url' => $published ? route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]) : null,
            'preview_url' => route('blog.preview.open', ['post' => $post->uuid]),
        ];
    }
}
