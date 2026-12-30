<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Requests;

use App\Domains\AssessmentDictionary\Support\AssessmentFileType;
use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Bags of the assessment dictionary endpoints (AdminAssessmentDictionaryController, PhysioLibraryController). Field
 * names are the API's and its 422 keys; category ids are EncryptedId strings.
 */
final class AssessmentDictionaryRules
{
    /**
     * Create, rename or move a category; an empty `parent_id` is the top level.
     *
     * @return array<string, list<string>>
     */
    public static function category(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'string', 'max:2048'],
        ];
    }

    /**
     * Siblings in their new order (all under the same parent).
     *
     * @return array<string, list<string>>
     */
    public static function reorder(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required', 'string', 'max:2048'],
        ];
    }

    /**
     * Admin file list: a search, a category (with everything below it) and a page.
     *
     * @return array<string, list<string>>
     */
    public static function fileList(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'category' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * Physio library files: one category's own files, or a search across every category.
     *
     * @return array<string, list<string>>
     */
    public static function libraryFiles(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'category' => ['sometimes', 'nullable', 'string', 'max:2048'],
        ];
    }

    /**
     * Upload a new document (`$creating`) or edit one, where a new `file` replaces the stored document.
     *
     * @return array<string, list<string|Closure>>
     */
    public static function file(bool $creating): array
    {
        return [
            'category_id' => ['required', 'string', 'max:2048'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'file' => [
                $creating ? 'required' : 'sometimes',
                'file',
                'max:'.AssessmentFileType::MAX_KILOBYTES,
                'extensions:'.implode(',', AssessmentFileType::extensions()),
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile && ! AssessmentFileType::accepts($value)) {
                        $fail('The file must be a PDF, Word, Excel, PowerPoint or image (JPG, PNG, WebP) document.');
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public static function fileAttributes(): array
    {
        return ['category_id' => 'category', 'sort_order' => 'order'];
    }

    /**
     * `inline=1` asks for a link that opens a PDF or image in the tab.
     *
     * @return array<string, list<string>>
     */
    public static function link(): array
    {
        return ['inline' => ['sometimes', 'boolean']];
    }
}
