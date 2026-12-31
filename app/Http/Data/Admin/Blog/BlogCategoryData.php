<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Presenters\BlogCategoryPresenter;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A blog category. */
#[MapOutputName(SnakeCaseMapper::class)]
final class BlogCategoryData extends Data
{
    public function __construct(
        public string $id,
        public string $nameEn,
        public string $nameAr,
        /** '' when the French name is the English one. */
        public string $nameFr,
        public string $slug,
        public ?string $descriptionEn,
        public ?string $descriptionAr,
        public ?string $descriptionFr,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public bool $isActive,
        public int $sortOrder,
        public int $postsCount,
    ) {}

    public static function forCategory(BlogCategory $category): self
    {
        return new self(
            id: EncryptedId::encode((int) $category->id),
            nameEn: (string) $category->name_en,
            nameAr: (string) $category->name_ar,
            nameFr: (string) $category->name_fr,
            slug: (string) $category->slug,
            descriptionEn: $category->description_en,
            descriptionAr: $category->description_ar,
            descriptionFr: $category->description_fr,
            metaTitle: $category->meta_title,
            metaDescription: $category->meta_description,
            isActive: (bool) $category->is_active,
            sortOrder: (int) $category->sort_order,
            postsCount: BlogCategoryPresenter::postsCount($category),
        );
    }
}
