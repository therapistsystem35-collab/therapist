<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Requests;

use Illuminate\Validation\Rule;

/**
 * The shared inbox (/api/me/notifications): list filters, and the selection a bulk read or delete acts on
 * (`ids`, or `allFiltered` with the list filters).
 */
final class NotificationInboxRules
{
    /** @var list<string> */
    public const array TABS = ['all', 'unread', 'system', 'activity'];

    /** @var list<string> */
    public const array RANGES = ['today', 'this_week', 'this_month', 'all_time', 'custom'];

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function list(): array
    {
        return [
            'tab' => ['sometimes', 'string', Rule::in(self::TABS)],
            'range' => ['sometimes', 'string', Rule::in(self::RANGES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function selection(): array
    {
        return [
            'ids' => ['sometimes', 'array'],
            'ids.*' => ['string'],
            'allFiltered' => ['sometimes', 'array'],
            'allFiltered.tab' => ['sometimes', 'string', Rule::in(self::TABS)],
            'allFiltered.range' => ['sometimes', 'string', Rule::in(self::RANGES)],
            'allFiltered.from' => ['nullable', 'date'],
            'allFiltered.to' => ['nullable', 'date'],
            'allFiltered.search' => ['nullable', 'string', 'max:200'],
        ];
    }
}
