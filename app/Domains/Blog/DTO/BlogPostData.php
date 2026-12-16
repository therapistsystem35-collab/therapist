<?php

declare(strict_types=1);

namespace App\Domains\Blog\DTO;

final readonly class BlogPostData
{
    /**
     * @param  null|list<array{question:string,answer:string}>  $faqs
     * @param  list<int>  $relatedPostIds  hand-picked related posts, in order
     */
    public function __construct(
        public string $translationGroupId,
        public string $locale,
        public ?int $categoryId,
        public int $authorId,
        public ?int $blogAuthorId,
        public string $title,
        public string $slug,
        public string $excerpt,
        public string $tldr,
        public string $body,
        public ?array $faqs,
        public ?string $reviewerName,
        public ?string $reviewerCredentials,
        public ?string $reviewedAt,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public string $robots,
        public ?string $canonicalUrl = null,
        public ?string $primaryKeyword = null,
        public array $relatedPostIds = [],
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['translation_group_id'], (string) $data['locale'],
            filled($data['blog_category_id'] ?? null) ? (int) $data['blog_category_id'] : null,
            (int) $data['author_id'],
            filled($data['blog_author_id'] ?? null) ? (int) $data['blog_author_id'] : null,
            trim((string) $data['title']), trim((string) $data['slug']),
            trim((string) $data['excerpt']), trim((string) ($data['tldr'] ?? '')), (string) $data['body'],
            self::faqs($data['faqs'] ?? null),
            self::text($data['reviewer_name'] ?? null),
            self::text($data['reviewer_credentials'] ?? null),
            self::text($data['reviewed_at'] ?? null),
            self::text($data['meta_title'] ?? null),
            self::text($data['meta_description'] ?? null),
            (string) ($data['robots'] ?? 'index,follow'),
            self::text($data['canonical_url'] ?? null),
            self::text($data['primary_keyword'] ?? null),
            array_values(array_unique(array_map('intval', (array) ($data['related_post_ids'] ?? [])))),
        );
    }

    /** @return array<string,mixed> */
    public function attributes(): array
    {
        return [
            'translation_group_id' => $this->translationGroupId, 'locale' => $this->locale,
            'blog_category_id' => $this->categoryId, 'author_id' => $this->authorId, 'blog_author_id' => $this->blogAuthorId,
            'title' => $this->title, 'slug' => $this->slug, 'excerpt' => $this->excerpt,
            'tldr' => $this->tldr, 'body' => $this->body, 'faqs' => $this->faqs,
            'reviewer_name' => $this->reviewerName, 'reviewer_credentials' => $this->reviewerCredentials,
            'reviewed_at' => $this->reviewerName !== null ? $this->reviewedAt : null,
            'meta_title' => $this->metaTitle, 'meta_description' => $this->metaDescription, 'robots' => $this->robots,
            'canonical_url' => $this->canonicalUrl, 'primary_keyword' => $this->primaryKeyword,
        ];
    }

    /**
     * FAQs always leave here as a list of {question, answer} strings with both filled, whatever keys came in,
     * so the FAQPage JSON-LD built from them can never break.
     *
     * @return null|list<array{question:string,answer:string}>
     */
    public static function faqs(mixed $faqs): ?array
    {
        if (! is_array($faqs)) {
            return null;
        }

        $clean = [];
        foreach ($faqs as $faq) {
            if (! is_array($faq)) {
                continue;
            }
            $question = trim((string) ($faq['question'] ?? ''));
            $answer = trim((string) ($faq['answer'] ?? ''));
            if ($question !== '' && $answer !== '') {
                $clean[] = ['question' => $question, 'answer' => $answer];
            }
        }

        return $clean === [] ? null : $clean;
    }

    private static function text(mixed $value): ?string
    {
        return filled($value) ? trim((string) $value) : null;
    }
}
