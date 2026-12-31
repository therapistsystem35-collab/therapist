<?php

declare(strict_types=1);

namespace App\Domains\Blog\DTO;

use App\Domains\Blog\Support\BlogLocale;

final readonly class BlogPostData
{
    /**
     * @param  array<string, BlogPostTextData>  $translations  the languages the post is written in, by locale
     * @param  list<int>  $relatedPostIds  hand-picked related posts, in order
     */
    public function __construct(
        public ?int $categoryId,
        public int $authorId,
        public ?int $blogAuthorId,
        public array $translations,
        public ?string $reviewerName,
        public ?string $reviewerCredentials,
        public ?string $reviewedAt,
        public string $robots,
        public ?string $canonicalUrl = null,
        public array $relatedPostIds = [],
    ) {}

    /**
     * @param  array<string,mixed>  $data  shared fields, and `translations` keyed by locale
     */
    public static function fromArray(array $data): self
    {
        $translations = [];
        foreach (BlogLocale::CONTENT as $locale) {
            $text = $data['translations'][$locale] ?? null;
            if (is_array($text)) {
                $translations[$locale] = BlogPostTextData::fromArray($locale, $text);
            }
        }

        return new self(
            filled($data['blog_category_id'] ?? null) ? (int) $data['blog_category_id'] : null,
            (int) $data['author_id'],
            filled($data['blog_author_id'] ?? null) ? (int) $data['blog_author_id'] : null,
            $translations,
            self::text($data['reviewer_name'] ?? null),
            self::text($data['reviewer_credentials'] ?? null),
            self::text($data['reviewed_at'] ?? null),
            (string) ($data['robots'] ?? 'index,follow'),
            self::text($data['canonical_url'] ?? null),
            array_values(array_unique(array_map('intval', (array) ($data['related_post_ids'] ?? [])))),
        );
    }

    /** The blog_posts columns (everything but the text). @return array<string,mixed> */
    public function attributes(): array
    {
        return [
            'blog_category_id' => $this->categoryId, 'author_id' => $this->authorId, 'blog_author_id' => $this->blogAuthorId,
            'reviewer_name' => $this->reviewerName, 'reviewer_credentials' => $this->reviewerCredentials,
            'reviewed_at' => $this->reviewerName !== null ? $this->reviewedAt : null,
            'robots' => $this->robots, 'canonical_url' => $this->canonicalUrl,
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
