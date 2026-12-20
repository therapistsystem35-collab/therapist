<?php

declare(strict_types=1);

namespace App\Domains\Finance\Requests;

/**
 * The period of the physio income statement and analysis pages: a period pill, or a custom
 * dateFrom / dateTo pair (both `yyyy-MM-dd`). `remember` stores the pill as the default.
 */
final class StatementPeriodRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'period' => ['nullable', 'in:weekly,monthly,yearly'],
            'dateFrom' => ['nullable', 'date_format:Y-m-d'],
            'dateTo' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rememberRules(): array
    {
        return [
            'period' => ['required', 'in:weekly,monthly,yearly'],
        ];
    }
}
