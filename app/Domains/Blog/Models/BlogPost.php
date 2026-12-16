<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

final class BlogPost extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid', 'translation_group_id', 'locale', 'blog_category_id', 'author_id', 'blog_author_id', 'title', 'slug',
        'excerpt', 'tldr', 'body', 'faqs', 'reviewer_name', 'reviewer_credentials', 'reviewed_at', 'status',
        'published_at', 'content_updated_at', 'meta_title', 'meta_description', 'robots', 'canonical_url', 'primary_keyword',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'faqs' => 'array',
            'status' => BlogPostStatus::class,
            'published_at' => 'immutable_datetime',
            'content_updated_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_date',
            'reading_time_minutes' => 'integer',
        ];
    }

    /** Reading time is stored (cards show it without loading the body's word count) and recomputed whenever the body changes. */
    protected static function booted(): void
    {
        self::saving(static function (self $post): void {
            if ($post->isDirty('body') || ! $post->exists) {
                $post->reading_time_minutes = self::minutesFor((string) $post->body);
            }
        });
    }

    public static function minutesFor(string $body): int
    {
        $words = preg_split('/\s+/u', trim(strip_tags($body)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return max(1, (int) ceil(count($words) / 200));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** The public author (blog_authors) the byline credits; `author` is the admin user who wrote the post. */
    public function blogAuthor(): BelongsTo
    {
        return $this->belongsTo(BlogAuthor::class, 'blog_author_id');
    }

    /** Related posts chosen by hand, in the editor's order. */
    public function relatedPosts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'blog_post_related', 'blog_post_id', 'related_post_id')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    public function slugRedirects(): HasMany
    {
        return $this->hasMany(BlogSlugRedirect::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(BlogPostImage::class);
    }

    public function featuredImage(): HasOne
    {
        return $this->hasOne(BlogPostImage::class)->where('role', BlogImageRole::Featured->value);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', BlogPostStatus::Published->value);
    }

    /** Published and due: a post published with a future published_at stays hidden until then (scheduling). */
    public function scopePublic(Builder $query): Builder
    {
        return $query->published()->where('published_at', '<=', now());
    }

    public function readingTime(): int
    {
        return max(1, (int) ($this->reading_time_minutes ?? self::minutesFor((string) $this->body)));
    }

    /** The byline name: the public author with credentials, else the admin user who wrote the post. */
    public function bylineName(): string
    {
        return $this->blogAuthor?->displayName() ?? (string) $this->author?->getDisplayName();
    }
}
