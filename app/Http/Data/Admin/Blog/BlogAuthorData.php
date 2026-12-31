<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Models\BlogAuthor;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A blog author. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlogAuthorData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $slug,
        public ?string $jobTitle,
        public ?string $credentials,
        public ?string $bioEn,
        public ?string $bioAr,
        public ?string $bioFr,
        public ?string $linkedinUrl,
        public bool $isActive,
        public ?string $photoUrl,
        public int $postsCount,
    ) {}

    public static function forAuthor(BlogAuthor $author): self
    {
        return new self(
            id: EncryptedId::encode((int) $author->id),
            name: (string) $author->name,
            slug: (string) $author->slug,
            jobTitle: $author->job_title,
            credentials: $author->credentials,
            bioEn: $author->bio_en,
            bioAr: $author->bio_ar,
            bioFr: $author->bio_fr,
            linkedinUrl: $author->linkedin_url,
            isActive: (bool) $author->is_active,
            photoUrl: $author->photoUrl(),
            postsCount: (int) ($author->getAttribute('posts_count') ?? 0),
        );
    }
}
