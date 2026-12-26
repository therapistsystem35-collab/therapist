<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

/** The display currency of the physio income statement. */
final class TherapistCurrencyRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'currency' => ['required', 'in:USD,LBP'],
        ];
    }
}
