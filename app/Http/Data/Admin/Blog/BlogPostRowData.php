<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A post in the admin blog list. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlogPostRowData extends Data
{
    public function __construct(
        public string $id,
        public string $title,
        /** EN or AR */
        public string $locale,
        public string $category,
        /** Published or Draft */
        public string $status,
        public bool $trashed,
        public ?string $publishedAt,
        public ?string $updatedAt,
        public ?string $updatedExact,
        public ?string $thumbnail,
        public ?string $viewUrl,
        public string $previewUrl,
    ) {}

    public static function forPost(BlogPost $post): self
    {
        $featured = $post->featuredImage;
        $trashed = $post->trashed();
        $published = $post->status === BlogPostStatus::Published && ! $trashed;

        return new self(
            id: EncryptedId::encode((int) $post->id),
            title: (string) $post->title,
            locale: strtoupper((string) $post->locale),
            category: $post->category->name_en ?? 'Uncategorized',
            status: $published ? 'Published' : 'Draft',
            trashed: $trashed,
            publishedAt: $post->published_at?->format(DisplayDate::FORMAT),
            updatedAt: $post->updated_at?->diffForHumans(),
            updatedExact: $post->updated_at?->format('M j, Y H:i'),
            thumbnail: $featured !== null ? app(BlogContentRenderer::class)->imageUrl($featured->setRelation('post', $post), 'card') : null,
            viewUrl: $published ? route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]) : null,
            previewUrl: route('blog.preview.open', ['post' => $post->uuid]),
        );
    }
}
