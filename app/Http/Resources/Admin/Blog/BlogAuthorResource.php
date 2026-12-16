<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Models\BlogAuthor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One admin blog author; field names match the form (name, slug, job_title, credentials, bio_en, bio_ar, linkedin_url, is_active).
 *
 * @mixin BlogAuthor
 */
final class BlogAuthorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BlogAuthor $author */
        $author = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $author->id),
            'name' => (string) $author->name,
            'slug' => (string) $author->slug,
            'job_title' => $author->job_title,
            'credentials' => $author->credentials,
            'bio_en' => $author->bio_en,
            'bio_ar' => $author->bio_ar,
            'linkedin_url' => $author->linkedin_url,
            'is_active' => (bool) $author->is_active,
            'photo_url' => $author->photoUrl(),
            'posts_count' => (int) ($author->posts_count ?? 0),
        ];
    }

    /**
     * `meta` of the list and single-author answers.
     *
     * @return array{arabic_enabled: bool}
     */
    public static function meta(): array
    {
        return ['arabic_enabled' => (bool) config('blog.arabic_enabled')];
    }
}
