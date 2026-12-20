<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Presenters\BlogCategoryPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One admin blog category; field names match the form (name_en, name_ar, description_en, description_ar, is_active, sort_order).
 *
 * @mixin BlogCategory
 */
final class BlogCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var BlogCategory $category */
        $category = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $category->id),
            'name_en' => (string) $category->name_en,
            'name_ar' => (string) $category->name_ar,
            'slug' => (string) $category->slug,
            'description_en' => $category->description_en,
            'description_ar' => $category->description_ar,
            'meta_title' => $category->meta_title,
            'meta_description' => $category->meta_description,
            'is_active' => (bool) $category->is_active,
            'sort_order' => (int) $category->sort_order,
            'posts_count' => BlogCategoryPresenter::postsCount($category),
        ];
    }

    /**
     * `meta` of the list answer.
     *
     * @return array{arabic_enabled: bool}
     */
    public static function listMeta(): array
    {
        return ['arabic_enabled' => (bool) config('blog.arabic_enabled')];
    }

    /**
     * `meta` of the single-category answer.
     *
     * @return array{arabic_enabled: bool, delete_blocked: bool, delete_message: string}
     */
    public static function showMeta(BlogCategory $category): array
    {
        return [
            ...self::listMeta(),
            'delete_blocked' => BlogCategoryPresenter::postsCount($category) > 0,
            'delete_message' => BlogCategoryPresenter::deleteMessage($category),
        ];
    }
}
