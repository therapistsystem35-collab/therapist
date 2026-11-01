<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\CustomDateRange;
use App\Core\Support\CustomDateRangeException;
use App\Core\Support\PhysioUiPrefs;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Period + custom From/To shared by Income Statement and Analysis.
 * Field names stay dateFrom / dateTo so a 422 matches the Livewire pages.
 */
final class PhysioPeriodInput
{
    /**
     * @return array{0: string, 1: string, 2: string}
     */
    public static function read(Request $request): array
    {
        $request->merge([
            'dateFrom' => $request->input('dateFrom') ?: null,
            'dateTo' => $request->input('dateTo') ?: null,
        ]);

        $data = $request->validate([
            'period' => ['nullable', 'in:weekly,monthly,yearly'],
            'dateFrom' => ['nullable', 'date_format:Y-m-d'],
            'dateTo' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $period = (string) ($data['period'] ?? PhysioUiPrefs::defaultPeriod('monthly'));

        try {
            [$from, $to] = CustomDateRange::requirePair(
                (string) ($data['dateFrom'] ?? ''),
                (string) ($data['dateTo'] ?? ''),
            );
        } catch (CustomDateRangeException $exception) {
            throw ValidationException::withMessages([
                'dateFrom' => $exception->getMessage(),
            ]);
        }

        return [$period, $from, $to];
    }
}
