<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Blog;

use App\Core\Support\EncryptedId;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Support\BlogPublishChecklist;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * `options` of the admin post list and editor: category pickers, publish checklist, slug host, inline image URL template.
 */
final class BlogPostFormOptionsResource extends JsonResource
{
    /**
     * @param  Collection<int, BlogCategory>  $categories
     */
    public function __construct(Collection $categories)
    {
        parent::__construct($categories);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, BlogCategory> $categories */
        $categories = $this->resource;

        return [
            'arabic_enabled' => (bool) config('blog.arabic_enabled'),
            'categories' => $categories->map(fn (BlogCategory $category): array => [
                'id' => EncryptedId::encode((int) $category->id),
                'name' => (string) $category->name_en,
            ])->values()->all(),
            'checklist' => collect(BlogPublishChecklist::items())
                ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
            'host' => (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'theralink.cloud'),
            'media_template' => route('blog.media', ['postUuid' => 'POST_UUID', 'imageUuid' => 'IMAGE_UUID', 'variant' => 'hero']),
        ];
    }
}
