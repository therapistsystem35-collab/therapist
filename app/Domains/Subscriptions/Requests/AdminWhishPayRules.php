<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Requests;

/**
 * Query bag of the admin Whish Pay test page.
 */
final class AdminWhishPayRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function show(): array
    {
        return [
            'external_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
