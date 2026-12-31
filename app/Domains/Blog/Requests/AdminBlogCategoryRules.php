<?php

declare(strict_types=1);

namespace App\Domains\Blog\Requests;

/**
 * Bags of the admin blog category endpoints (AdminBlogCategoryController). Field names are the API's and its 422 keys.
 */
final class AdminBlogCategoryRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function list(): array
    {
        return ['search' => ['sometimes', 'nullable', 'string', 'max:254']];
    }

    /**
     * Create and edit form; `name_ar` is required while the Arabic blog is on.
     *
     * @return array<string, list<string>>
     */
    public static function form(bool $arabicEnabled): array
    {
        return [
            'name_en' => ['required', 'string', 'max:120'],
            'name_ar' => [$arabicEnabled ? 'required' : 'nullable', 'string', 'max:120'],
            'description_en' => ['nullable', 'string'],
            'description_ar' => ['nullable', 'string'],
            // French is optional: an empty French name reads the English one.
            'name_fr' => ['nullable', 'string', 'max:120'],
            'description_fr' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:60'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function formAttributes(): array
    {
        return [
            'name_en' => 'name (English)',
            'name_ar' => 'name (Arabic)',
            'description_en' => 'description (English)',
            'description_ar' => 'description (Arabic)',
            'name_fr' => 'name (French)',
            'description_fr' => 'description (French)',
            'sort_order' => 'order',
            'meta_title' => 'meta title',
            'meta_description' => 'meta description',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function active(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function reorder(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string', 'max:2048'],
        ];
    }
}
