<?php

declare(strict_types=1);

namespace App\Core\Audit\Requests;

/**
 * The admin system activity feed query. Unknown filter values fall back to `all` in the controller;
 * the cursor stays an opaque token.
 */
final class SystemActivityListRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:254'],
            'panel' => ['sometimes', 'nullable', 'string', 'max:32'],
            'action' => ['sometimes', 'nullable', 'string', 'max:254'],
            'actor' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'entity' => ['sometimes', 'nullable', 'string', 'max:254'],
            'date_preset' => ['sometimes', 'nullable', 'string', 'max:16'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'nullable', 'integer'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:2048'],
        ];
    }
}
