<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostTranslation;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One language of the post editor (BlogPostFormData::$translations); a language the post is not written in is empty. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlogPostTextFormData extends Data
{
    /**
     * @param  list<array<string, mixed>>  $faqs  {question, answer}
     */
    public function __construct(
        public string $title,
        public string $slug,
        public string $excerpt,
        public string $tldr,
        public string $body,
        public array $faqs,
        public string $metaTitle,
        public string $metaDescription,
        public string $primaryKeyword,
        /** The language is published: changing its slug keeps the old URL as a 301. */
        public bool $slugRedirects,
        /** The language's public URL while the post is published. */
        public ?string $viewUrl,
    ) {}

    public static function forText(BlogPost $post, string $locale, ?BlogPostTranslation $text): self
    {
        $published = $post->status === BlogPostStatus::Published && ! $post->trashed();

        return new self(
            title: (string) $text?->title,
            slug: (string) $text?->slug,
            excerpt: (string) $text?->excerpt,
            tldr: (string) $text?->tldr,
            body: (string) $text?->body,
            faqs: $text->faqs ?? [],
            metaTitle: (string) $text?->meta_title,
            metaDescription: (string) $text?->meta_description,
            primaryKeyword: (string) $text?->primary_keyword,
            slugRedirects: $text !== null && $post->published_at !== null,
            viewUrl: $text !== null && $published ? route('blog.show', ['locale' => $locale, 'slug' => $text->slug]) : null,
        );
    }
}
