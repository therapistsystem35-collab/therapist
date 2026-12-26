<?php

declare(strict_types=1);

namespace App\Domains\Storage\Requests;

/**
 * The admin storage overview query: a search term and the page.
 */
final class AdminStorageListRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
