<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A public blog author: the expert a post is credited to in the byline and the BlogPosting JSON-LD. */
final class BlogAuthor extends Model
{
    protected $fillable = [
        'uuid', 'name', 'slug', 'photo_path', 'job_title', 'credentials', 'bio_en', 'bio_ar', 'linkedin_url', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<BlogPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class, 'blog_author_id');
    }

    /** "Maya Haddad, PT, DPT": the name with the credentials, as the byline shows it. */
    public function displayName(): string
    {
        return filled($this->credentials) ? $this->name.', '.$this->credentials : (string) $this->name;
    }

    public function bio(string $locale): ?string
    {
        $bio = $locale === 'ar' && filled($this->bio_ar) ? $this->bio_ar : $this->bio_en;

        return filled($bio) ? (string) $bio : null;
    }

    public function photoUrl(): ?string
    {
        if (blank($this->photo_path)) {
            return null;
        }

        return route('blog.author-photo', ['authorUuid' => $this->uuid, 'v' => $this->updated_at?->getTimestamp()]);
    }
}
