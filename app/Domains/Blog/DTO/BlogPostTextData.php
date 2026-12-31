<?php

declare(strict_types=1);

namespace App\Domains\Blog\DTO;

/** One language of a post, as BlogPostService saves it into blog_post_translations. */
final readonly class BlogPostTextData
{
    /**
     * @param  null|list<array{question:string,answer:string}>  $faqs
     */
    public function __construct(
        public string $locale,
        public string $title,
        public string $slug,
        public string $excerpt,
        public string $tldr,
        public string $body,
        public ?array $faqs,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public ?string $primaryKeyword,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(string $locale, array $data): self
    {
        return new self(
            $locale,
            trim((string) ($data['title'] ?? '')),
            trim((string) ($data['slug'] ?? '')),
            trim((string) ($data['excerpt'] ?? '')),
            trim((string) ($data['tldr'] ?? '')),
            (string) ($data['body'] ?? ''),
            BlogPostData::faqs($data['faqs'] ?? null),
            self::text($data['meta_title'] ?? null),
            self::text($data['meta_description'] ?? null),
            self::text($data['primary_keyword'] ?? null),
        );
    }

    /** @return array<string,mixed> */
    public function attributes(): array
    {
        return [
            'locale' => $this->locale, 'title' => $this->title, 'slug' => $this->slug, 'excerpt' => $this->excerpt,
            'tldr' => $this->tldr, 'body' => $this->body, 'faqs' => $this->faqs, 'meta_title' => $this->metaTitle,
            'meta_description' => $this->metaDescription, 'primary_keyword' => $this->primaryKeyword,
        ];
    }

    private static function text(mixed $value): ?string
    {
        return filled($value) ? trim((string) $value) : null;
    }
}
