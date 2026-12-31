<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Support\BlogLocale;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\App;

/**
 * A blog post: what every language shares (category, authors, reviewer, pictures, status, dates). Its text lives in
 * one BlogPostTranslation per language. `$post->title`, `->slug`, `->body`… read the translation chosen with
 * localize() (the reader's language, else the first one the post has in BlogLocale::fallbackOrder()); without a
 * call they read the app locale's choice. `$post->locale` is the language of that text.
 *
 * @property int $id
 * @property string $uuid
 * @property null|int $blog_category_id
 * @property int $author_id
 * @property null|int $blog_author_id
 * @property null|string $reviewer_name
 * @property null|string $reviewer_credentials
 * @property null|CarbonImmutable $reviewed_at
 * @property BlogPostStatus $status
 * @property null|CarbonImmutable $published_at
 * @property null|CarbonImmutable $content_updated_at
 * @property string $robots
 * @property null|string $canonical_url
 * @property int $created_by
 * @property int $updated_by
 * @property null|CarbonImmutable $created_at
 * @property null|CarbonImmutable $updated_at
 * @property null|CarbonImmutable $deleted_at
 * @property-read string $locale
 * @property-read string $title
 * @property-read string $slug
 * @property-read string $excerpt
 * @property-read string $tldr
 * @property-read string $body
 * @property-read null|list<array{question: string, answer: string}> $faqs
 * @property-read null|string $meta_title
 * @property-read null|string $meta_description
 * @property-read null|string $primary_keyword
 * @property-read int $reading_time_minutes
 * @property-read Collection<int, BlogPostTranslation> $translations
 */
final class BlogPost extends Model
{
    use SoftDeletes;

    /** The language localize() chose; null reads the app locale. */
    private ?string $readLocale = null;

    protected $fillable = [
        'uuid', 'blog_category_id', 'author_id', 'blog_author_id', 'reviewer_name', 'reviewer_credentials', 'reviewed_at',
        'status', 'published_at', 'content_updated_at', 'robots', 'canonical_url', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => BlogPostStatus::class,
            'published_at' => 'immutable_datetime',
            'content_updated_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public static function minutesFor(string $body): int
    {
        $words = preg_split('/\s+/u', trim(strip_tags($body)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return max(1, (int) ceil(count($words) / 200));
    }

    /** @return HasMany<BlogPostTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(BlogPostTranslation::class);
    }

    /** The post's text in exactly this language, or null. */
    public function translationIn(string $locale): ?BlogPostTranslation
    {
        return $this->translations->firstWhere('locale', $locale);
    }

    /** The text to show a reader of $locale: that language, else the first the post has in the fallback order. */
    public function bestTranslation(string $locale): ?BlogPostTranslation
    {
        foreach (BlogLocale::fallbackOrder($locale) as $candidate) {
            $translation = $this->translationIn($candidate);
            if ($translation !== null) {
                return $translation;
            }
        }

        return null;
    }

    /** Reads the post in $locale (with the fallback) from now on. */
    public function localize(string $locale): static
    {
        $this->readLocale = $locale;

        return $this;
    }

    /**
     * The translation the text attributes read: the localize() choice, else the app locale's. Only the locale is kept
     * (not the model), so it follows the translations after a refresh() or a save.
     */
    public function current(): ?BlogPostTranslation
    {
        return $this->bestTranslation($this->readLocale ?? App::getLocale());
    }

    /** The languages the post is written in, in BlogLocale::CONTENT order. @return list<string> */
    public function languages(): array
    {
        $have = $this->translations->pluck('locale')->all();

        return array_values(array_filter(BlogLocale::CONTENT, static fn (string $locale): bool => in_array($locale, $have, true)));
    }

    /** @return Attribute<string, never> */
    protected function locale(): Attribute
    {
        return Attribute::get(fn (): string => (string) ($this->current()->locale ?? 'en'));
    }

    /** @return Attribute<string, never> */
    protected function title(): Attribute
    {
        return Attribute::get(fn (): string => (string) ($this->current()->title ?? ''));
    }

    /** @return Attribute<string, never> */
    protected function slug(): Attribute
    {
        return Attribute::get(fn (): string => (string) ($this->current()->slug ?? ''));
    }

    /** @return Attribute<string, never> */
    protected function excerpt(): Attribute
    {
        return Attribute::get(fn (): string => (string) ($this->current()->excerpt ?? ''));
    }

    /** @return Attribute<string, never> */
    protected function tldr(): Attribute
    {
        return Attribute::get(fn (): string => (string) ($this->current()->tldr ?? ''));
    }

    /** @return Attribute<string, never> */
    protected function body(): Attribute
    {
        return Attribute::get(fn (): string => (string) ($this->current()->body ?? ''));
    }

    /** @return Attribute<null|list<array{question: string, answer: string}>, never> */
    protected function faqs(): Attribute
    {
        return Attribute::get(fn (): ?array => $this->current()?->faqs);
    }

    /** @return Attribute<null|string, never> */
    protected function metaTitle(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->current()?->meta_title);
    }

    /** @return Attribute<null|string, never> */
    protected function metaDescription(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->current()?->meta_description);
    }

    /** @return Attribute<null|string, never> */
    protected function primaryKeyword(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->current()?->primary_keyword);
    }

    /** @return Attribute<int, never> */
    protected function readingTimeMinutes(): Attribute
    {
        return Attribute::get(fn (): int => (int) ($this->current()->reading_time_minutes ?? 1));
    }

    /** @return BelongsTo<BlogCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * The public author (blog_authors) the byline credits; `author` is the admin user who wrote the post.
     *
     * @return BelongsTo<BlogAuthor, $this>
     */
    public function blogAuthor(): BelongsTo
    {
        return $this->belongsTo(BlogAuthor::class, 'blog_author_id');
    }

    /**
     * Related posts chosen by hand, in the editor's order.
     *
     * @return BelongsToMany<self, $this>
     */
    public function relatedPosts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'blog_post_related', 'blog_post_id', 'related_post_id')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /** @return HasMany<BlogSlugRedirect, $this> */
    public function slugRedirects(): HasMany
    {
        return $this->hasMany(BlogSlugRedirect::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<BlogPostImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(BlogPostImage::class);
    }

    /** @return HasOne<BlogPostImage, $this> */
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
        return max(1, $this->reading_time_minutes);
    }

    /** The byline name: the public author with credentials, else the admin user who wrote the post. */
    public function bylineName(): string
    {
        return $this->blogAuthor?->displayName() ?? (string) $this->author?->getDisplayName();
    }
}
