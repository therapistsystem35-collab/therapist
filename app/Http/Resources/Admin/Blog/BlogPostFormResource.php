<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Services\BlogContentRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin post editor's form state; field names match the `data.*` form fields.
 *
 * @mixin BlogPost
 */
final class BlogPostFormResource extends JsonResource
{
    /**
     * @param  string|null  $categoryKey  the category's id exactly as the options list sends it (EncryptedId is
     *                                    not deterministic), so the editor can show the saved category as selected
     */
    /**
     * @param  list<string>  $relatedKeys
     */
    public function __construct(
        BlogPost $resource,
        private readonly ?string $categoryKey = null,
        private readonly ?string $authorKey = null,
        private readonly array $relatedKeys = [],
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BlogPost $post */
        $post = $this->resource;
        $post->loadMissing(['featuredImage', 'images']);
        $renderer = app(BlogContentRenderer::class);
        $featured = $post->featuredImage;
        $published = $post->status === BlogPostStatus::Published;

        return [
            'id' => EncryptedId::encode((int) $post->id),
            'uuid' => (string) $post->uuid,
            'translation_group_id' => (string) $post->translation_group_id,
            'locale' => (string) $post->locale,
            'blog_category_id' => $post->blog_category_id !== null ? ($this->categoryKey ?? EncryptedId::encode((int) $post->blog_category_id)) : null,
            'title' => (string) $post->title,
            'slug' => (string) $post->slug,
            'slug_locked' => false,
            'slug_redirects' => $post->published_at !== null,
            'excerpt' => (string) $post->excerpt,
            'tldr' => (string) $post->tldr,
            'body' => (string) $post->body,
            'faqs' => array_values($post->faqs ?? []),
            'reviewer_name' => $post->reviewer_name,
            'reviewer_credentials' => $post->reviewer_credentials,
            'reviewed_at' => $post->reviewed_at?->format('Y-m-d'),
            'blog_author_id' => $post->blog_author_id !== null ? $this->authorKey : null,
            'canonical_url' => $post->canonical_url,
            'primary_keyword' => $post->primary_keyword,
            'related_post_ids' => $this->relatedKeys,
            'trashed' => $post->trashed(),
            'meta_title' => $post->meta_title,
            'meta_description' => $post->meta_description,
            'hide_from_search' => $post->robots === 'noindex,follow',
            'status' => $published ? 'Published' : 'Draft',
            'published_at' => $post->published_at?->format('M j, Y · H:i'),
            'content_updated_at' => $post->content_updated_at?->format('M j, Y · H:i'),
            'featured_existing' => $featured !== null,
            'featured_alt' => (string) ($featured->alt ?? ''),
            'featured_caption' => (string) ($featured->caption ?? ''),
            'featured_url' => $featured !== null ? $renderer->imageUrl($featured->setRelation('post', $post), 'card') : null,
            'inline_images' => $post->images
                ->filter(fn (BlogPostImage $image): bool => $image->role === BlogImageRole::Inline)
                ->sortBy('id')
                ->values()
                ->map(fn (BlogPostImage $image): array => [
                    'id' => EncryptedId::encode((int) $image->id),
                    'uuid' => (string) $image->uuid,
                    'alt' => (string) $image->alt,
                    'caption' => (string) ($image->caption ?? ''),
                    'preview' => $renderer->imageUrl($image->setRelation('post', $post), 'card'),
                ])->all(),
            'view_url' => $published && ! $post->trashed() ? route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]) : null,
            'preview_url' => route('blog.preview.open', ['post' => $post->uuid]),
        ];
    }
}
