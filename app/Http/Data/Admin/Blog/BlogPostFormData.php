<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Services\BlogContentRenderer;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/blog-posts/{post}: the post editor. Category, author and related ids reuse the option ids. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlogPostFormData extends Data
{
    /**
     * @param  list<array<string, mixed>>  $faqs  {question, answer}
     * @param  list<string>  $relatedPostIds
     * @param  list<BlogInlineImageData>  $inlineImages
     */
    public function __construct(
        public string $id,
        public string $uuid,
        public string $translationGroupId,
        public string $locale,
        public ?string $blogCategoryId,
        public string $title,
        public string $slug,
        public bool $slugLocked,
        /** A published post's old slug redirects to the new one. */
        public bool $slugRedirects,
        public string $excerpt,
        public string $tldr,
        public string $body,
        public array $faqs,
        public ?string $reviewerName,
        public ?string $reviewerCredentials,
        /** Y-m-d */
        public ?string $reviewedAt,
        public ?string $blogAuthorId,
        public ?string $canonicalUrl,
        public ?string $primaryKeyword,
        public array $relatedPostIds,
        public bool $trashed,
        public ?string $metaTitle,
        public ?string $metaDescription,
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
        public ?string $viewUrl,
        public string $previewUrl,
    ) {}

    /**
     * @param  list<string>  $relatedKeys
     */
    public static function forPost(BlogPost $post, ?string $categoryKey = null, ?string $authorKey = null, array $relatedKeys = []): self
    {
        $post->loadMissing(['featuredImage', 'images']);
        $renderer = app(BlogContentRenderer::class);
        $featured = $post->featuredImage;
        $published = $post->status === BlogPostStatus::Published;

        return new self(
            id: EncryptedId::encode((int) $post->id),
            uuid: (string) $post->uuid,
            translationGroupId: (string) $post->translation_group_id,
            locale: (string) $post->locale,
            blogCategoryId: $post->blog_category_id !== null ? ($categoryKey ?? EncryptedId::encode((int) $post->blog_category_id)) : null,
            title: (string) $post->title,
            slug: (string) $post->slug,
            slugLocked: false,
            slugRedirects: $post->published_at !== null,
            excerpt: (string) $post->excerpt,
            tldr: (string) $post->tldr,
            body: (string) $post->body,
            faqs: array_values($post->faqs ?? []),
            reviewerName: $post->reviewer_name,
            reviewerCredentials: $post->reviewer_credentials,
            reviewedAt: $post->reviewed_at?->format('Y-m-d'),
            blogAuthorId: $post->blog_author_id !== null ? $authorKey : null,
            canonicalUrl: $post->canonical_url,
            primaryKeyword: $post->primary_keyword,
            relatedPostIds: $relatedKeys,
            trashed: $post->trashed(),
            metaTitle: $post->meta_title,
            metaDescription: $post->meta_description,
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
            viewUrl: $published && ! $post->trashed() ? route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]) : null,
            previewUrl: route('blog.preview.open', ['post' => $post->uuid]),
        );
    }
}
