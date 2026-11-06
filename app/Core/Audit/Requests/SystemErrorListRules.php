<?php

declare(strict_types=1);

namespace App\Core\Audit\Requests;

/**
 * The admin system errors table query: a search term and the page.
 */
final class SystemErrorListRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
