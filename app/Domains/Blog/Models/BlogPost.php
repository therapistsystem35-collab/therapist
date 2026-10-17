<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class BlogPost extends Model
{
    protected $fillable = [
        'uuid', 'translation_group_id', 'locale', 'blog_category_id', 'author_id', 'title', 'slug',
        'excerpt', 'summary', 'body', 'faqs', 'reviewer_name', 'reviewer_credentials', 'status',
        'published_at', 'content_updated_at', 'meta_title', 'meta_description', 'robots', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'faqs' => 'array',
            'status' => BlogPostStatus::class,
            'published_at' => 'immutable_datetime',
            'content_updated_at' => 'immutable_datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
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

    public function scopePublic(Builder $query): Builder
    {
        return $query->published();
    }

    public function readingTime(): int
    {
        $words = preg_split('/\s+/u', trim(strip_tags($this->body)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return max(1, (int) ceil(count($words) / 200));
    }
}
