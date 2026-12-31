<?php

declare(strict_types=1);

namespace App\Domains\Blog\Requests;

/**
 * Bags of the admin blog post endpoints (AdminBlogPostController). The form posts under `data.*`,
 * which are also its 422 keys.
 */
final class AdminBlogPostRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function list(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'status' => ['sometimes', 'nullable', 'in:draft,published,trashed'],
            'locale' => ['sometimes', 'nullable', 'in:en,ar,fr'],
            'category' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function form(): array
    {
        return [
            'data.blog_category_id' => ['required', 'string', 'max:2048'],
            // One block per language (en, ar, fr); BlogPostFormInput decides which languages are written.
            'data.translations' => ['required', 'array:en,ar,fr'],
            'data.translations.*' => ['array'],
            'data.translations.*.title' => ['nullable', 'string', 'max:255'],
            'data.translations.*.body' => ['nullable', 'string'],
            'data.translations.*.slug' => ['nullable', 'string', 'max:200', 'alpha_dash'],
            'data.translations.*.excerpt' => ['nullable', 'string'],
            'data.translations.*.tldr' => ['nullable', 'string', 'max:1000'],
            'data.translations.*.faqs' => ['nullable', 'array', 'list', 'max:20'],
            'data.translations.*.faqs.*.question' => ['required', 'string', 'max:255'],
            'data.translations.*.faqs.*.answer' => ['required', 'string'],
            'data.translations.*.meta_title' => ['nullable', 'string', 'max:60'],
            'data.translations.*.meta_description' => ['nullable', 'string', 'max:320'],
            'data.translations.*.primary_keyword' => ['nullable', 'string', 'max:120'],
            'data.hide_from_search' => ['sometimes', 'boolean'],
            'data.reviewer_name' => ['nullable', 'string', 'max:255'],
            'data.reviewer_credentials' => ['nullable', 'string', 'max:255'],
            'data.reviewed_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'data.blog_author_id' => ['nullable', 'string', 'max:2048'],
            'data.canonical_url' => ['nullable', 'url:https,http', 'max:2048'],
            'data.related_post_ids' => ['nullable', 'array', 'max:6'],
            'data.related_post_ids.*' => ['required', 'string', 'max:2048'],
            'data.featured_caption' => ['nullable', 'string', 'max:255'],
            'data.uuid' => ['nullable', 'uuid'],
            'data.featured_alt' => ['nullable', 'string', 'max:125'],
            'data.featured_existing' => ['sometimes', 'boolean'],
            'data.inline_images' => ['nullable', 'array'],
            'data.inline_images.*.id' => ['nullable', 'string', 'max:2048'],
            'data.inline_images.*.uuid' => ['required', 'uuid'],
            'data.inline_images.*.alt' => ['required', 'string', 'max:125'],
            'data.inline_images.*.caption' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function import(): array
    {
        return ['markdown' => ['required', 'string', 'max:204800']];
    }
}
