<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The text of a blog post in one language: what the reader sees (title, body, FAQs…) and what search engines read
 * (slug, meta title and description). The post itself holds what every language shares (BlogPost).
 *
 * @property int $id
 * @property int $blog_post_id
 * @property string $locale
 * @property string $title
 * @property string $slug
 * @property string $excerpt
 * @property string $tldr
 * @property string $body
 * @property null|list<array{question: string, answer: string}> $faqs
 * @property null|string $meta_title
 * @property null|string $meta_description
 * @property null|string $primary_keyword
 * @property int $reading_time_minutes
 * @property null|CarbonImmutable $created_at
 * @property null|CarbonImmutable $updated_at
 * @property-read BlogPost $post
 */
final class BlogPostTranslation extends Model
{
    /** The text fields one language of a post carries. */
    public const array TEXT_FIELDS = ['title', 'slug', 'excerpt', 'tldr', 'body', 'faqs', 'meta_title', 'meta_description', 'primary_keyword'];

    protected $fillable = [
        'blog_post_id', 'locale', 'title', 'slug', 'excerpt', 'tldr', 'body', 'faqs', 'meta_title', 'meta_description', 'primary_keyword',
    ];

    protected function casts(): array
    {
        return [
            'faqs' => 'array',
            'reading_time_minutes' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** Reading time is stored (cards show it without counting the body's words) and recomputed whenever the body changes. */
    protected static function booted(): void
    {
        self::saving(static function (self $translation): void {
            if ($translation->isDirty('body') || ! $translation->exists) {
                $translation->reading_time_minutes = BlogPost::minutesFor((string) $translation->body);
            }
        });
    }

    /** @return BelongsTo<BlogPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'blog_post_id');
    }
}
