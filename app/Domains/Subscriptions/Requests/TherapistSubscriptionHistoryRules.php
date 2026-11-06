<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Requests;

/**
 * Query bag of a therapist's subscription history on the admin therapist page.
 */
final class TherapistSubscriptionHistoryRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'validity_page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
