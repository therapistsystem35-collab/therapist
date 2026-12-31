<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Support\BlogLocale;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/blog-posts/{post}: the post editor. Category, author and related ids reuse the option ids. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlogPostFormData extends Data
{
    /**
     * @param  array<string, BlogPostTextFormData>  $translations  every language (en, ar, fr), empty when not written
     * @param  list<string>  $languages  the languages the post is written in
     * @param  list<string>  $relatedPostIds
     * @param  list<BlogInlineImageData>  $inlineImages
     */
    public function __construct(
        public string $id,
        public string $uuid,
        public ?string $blogCategoryId,
        public array $translations,
        public array $languages,
        public ?string $reviewerName,
        public ?string $reviewerCredentials,
        /** Y-m-d */
        public ?string $reviewedAt,
        public ?string $blogAuthorId,
        public ?string $canonicalUrl,
        public array $relatedPostIds,
        public bool $trashed,
        public bool $hideFromSearch,
        /** Published or Draft */
        public string $status,
        public ?string $publishedAt,
        public ?string $contentUpdatedAt,
        public bool $featuredExisting,
        public string $featuredAlt,
        public string $featuredCaption,
        public ?string $featuredUrl,
        public array $inlineImages,
        /** Add `?lang=xx` to preview one language. */
        public string $previewUrl,
    ) {}

    /**
     * @param  list<string>  $relatedKeys
     */
    public static function forPost(BlogPost $post, ?string $categoryKey = null, ?string $authorKey = null, array $relatedKeys = []): self
    {
        $post->loadMissing(['featuredImage', 'images', 'translations']);
        $renderer = app(BlogContentRenderer::class);
        $featured = $post->featuredImage;
        $published = $post->status === BlogPostStatus::Published;
        $translations = [];
        foreach (BlogLocale::CONTENT as $locale) {
            $translations[$locale] = BlogPostTextFormData::forText($post, $locale, $post->translationIn($locale));
        }

        return new self(
            id: EncryptedId::encode((int) $post->id),
            uuid: (string) $post->uuid,
            blogCategoryId: $post->blog_category_id !== null ? ($categoryKey ?? EncryptedId::encode((int) $post->blog_category_id)) : null,
            translations: $translations,
            languages: $post->languages(),
            reviewerName: $post->reviewer_name,
            reviewerCredentials: $post->reviewer_credentials,
            reviewedAt: $post->reviewed_at?->format('Y-m-d'),
            blogAuthorId: $post->blog_author_id !== null ? $authorKey : null,
            canonicalUrl: $post->canonical_url,
            relatedPostIds: $relatedKeys,
            trashed: $post->trashed(),
            hideFromSearch: $post->robots === 'noindex,follow',
            status: $published ? 'Published' : 'Draft',
            publishedAt: $post->published_at?->format('M j, Y · H:i'),
            contentUpdatedAt: $post->content_updated_at?->format('M j, Y · H:i'),
            featuredExisting: $featured !== null,
            featuredAlt: (string) ($featured->alt ?? ''),
            featuredCaption: (string) ($featured->caption ?? ''),
            featuredUrl: $featured !== null ? $renderer->imageUrl($featured->setRelation('post', $post), 'card') : null,
            inlineImages: $post->images
                ->filter(static fn (BlogPostImage $image): bool => $image->role === BlogImageRole::Inline)
                ->sortBy('id')
                ->values()
                ->map(static fn (BlogPostImage $image): BlogInlineImageData => new BlogInlineImageData(
                    id: EncryptedId::encode((int) $image->id),
                    uuid: (string) $image->uuid,
                    alt: (string) $image->alt,
                    caption: (string) ($image->caption ?? ''),
                    preview: $renderer->imageUrl($image->setRelation('post', $post), 'card'),
                ))->all(),
            previewUrl: route('blog.preview.open', ['post' => $post->uuid]),
        );
    }
}
