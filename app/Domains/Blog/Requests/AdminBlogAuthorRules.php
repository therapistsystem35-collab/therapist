<?php

declare(strict_types=1);

namespace App\Domains\Blog\Requests;

/**
 * Bags of the admin blog author endpoints (AdminBlogAuthorController). Field names are the API's and its 422 keys.
 */
final class AdminBlogAuthorRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function list(): array
    {
        return ['search' => ['sometimes', 'nullable', 'string', 'max:254']];
    }

    /**
     * Create and edit form (multipart: `photo` is the optional picture, `remove_photo` drops the saved one).
     *
     * @return array<string, list<string>>
     */
    public static function form(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:160', 'alpha_dash'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'credentials' => ['nullable', 'string', 'max:120'],
            'bio_en' => ['nullable', 'string', 'max:2000'],
            'bio_ar' => ['nullable', 'string', 'max:2000'],
            'bio_fr' => ['nullable', 'string', 'max:2000'],
            'linkedin_url' => ['nullable', 'url:https', 'max:2048', 'regex:#^https://([a-z]{2,3}\.)?linkedin\.com/#i'],
            'is_active' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'file', 'max:8192', 'mimetypes:image/jpeg,image/png,image/webp'],
            'remove_photo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function formAttributes(): array
    {
        return [
            'job_title' => 'job title',
            'bio_en' => 'bio (English)',
            'bio_ar' => 'bio (Arabic)',
            'bio_fr' => 'bio (French)',
            'linkedin_url' => 'LinkedIn URL',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['linkedin_url.regex' => 'Enter a linkedin.com profile URL.'];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function active(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
