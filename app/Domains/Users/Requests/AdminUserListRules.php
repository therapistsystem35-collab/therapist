<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

/**
 * The administrator accounts list.
 */
final class AdminUserListRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
