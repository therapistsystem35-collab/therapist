<?php

declare(strict_types=1);

namespace App\Domains\Users\Requests;

/**
 * The admin dashboard "Online accounts" lookup: the presence member ids (user ids) to name.
 */
final class OnlineAccountsRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'ids' => ['present', 'array', 'max:500'],
            'ids.*' => ['integer', 'min:1'],
        ];
    }
}
