<?php

declare(strict_types=1);

namespace App\Domains\Blog\DTO;

final readonly class BlogPostData
{
    /** @param null|list<array{question:string,answer:string}> $faqs */
    public function __construct(
        public string $translationGroupId,
        public string $locale,
        public ?int $categoryId,
        public int $authorId,
        public string $title,
        public string $slug,
        public string $excerpt,
        public string $summary,
        public string $body,
        public ?array $faqs,
        public ?string $reviewerName,
        public ?string $reviewerCredentials,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public string $robots,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['translation_group_id'], (string) $data['locale'],
            filled($data['blog_category_id'] ?? null) ? (int) $data['blog_category_id'] : null,
            (int) $data['author_id'], trim((string) $data['title']), trim((string) $data['slug']),
            trim((string) $data['excerpt']), trim((string) $data['summary']), (string) $data['body'],
            isset($data['faqs']) && is_array($data['faqs']) ? array_values($data['faqs']) : null,
            filled($data['reviewer_name'] ?? null) ? trim((string) $data['reviewer_name']) : null,
            filled($data['reviewer_credentials'] ?? null) ? trim((string) $data['reviewer_credentials']) : null,
            filled($data['meta_title'] ?? null) ? trim((string) $data['meta_title']) : null,
            filled($data['meta_description'] ?? null) ? trim((string) $data['meta_description']) : null,
            (string) ($data['robots'] ?? 'index,follow'),
        );
    }

    /** @return array<string,mixed> */
    public function attributes(): array
    {
        return [
            'translation_group_id' => $this->translationGroupId, 'locale' => $this->locale,
            'blog_category_id' => $this->categoryId, 'author_id' => $this->authorId,
            'title' => $this->title, 'slug' => $this->slug, 'excerpt' => $this->excerpt,
            'summary' => $this->summary, 'body' => $this->body, 'faqs' => $this->faqs,
            'reviewer_name' => $this->reviewerName, 'reviewer_credentials' => $this->reviewerCredentials,
            'meta_title' => $this->metaTitle, 'meta_description' => $this->metaDescription, 'robots' => $this->robots,
        ];
    }
}
