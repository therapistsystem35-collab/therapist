<?php

declare(strict_types=1);

namespace App\Domains\Blog\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A public blog author: the expert a post is credited to in the byline and the BlogPosting JSON-LD.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $slug
 * @property null|string $photo_path
 * @property null|string $job_title
 * @property null|string $credentials
 * @property null|string $bio_en
 * @property null|string $bio_ar
 * @property null|string $bio_fr
 * @property null|string $linkedin_url
 * @property bool $is_active
 * @property null|CarbonInterface $created_at
 * @property null|CarbonInterface $updated_at
 */
final class BlogAuthor extends Model
{
    protected $fillable = [
        'uuid', 'name', 'slug', 'photo_path', 'job_title', 'credentials', 'bio_en', 'bio_ar', 'bio_fr', 'linkedin_url', 'is_active',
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
        $own = in_array($locale, ['ar', 'fr'], true) ? $this->getAttribute('bio_'.$locale) : null;
        $bio = filled($own) ? $own : $this->bio_en;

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
