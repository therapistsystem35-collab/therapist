<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Finance\Support\CurrencyFormatter;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Carbon\Carbon;

class ExportIncomeStatementAction
{
    /**
     * Build a PDF for the income statement.
     * The caller (Filament Page) wraps it in response()->streamDownload(...).
     * Authorization is the caller's responsibility.
     */
    public function execute(
        IncomeStatementData $statement,
        Carbon $from,
        Carbon $to,
        string $therapistName,
        string $currency,
        float $lbpRate = 90000.0,
    ): DomPdf {
        $logoDataUri = ExportLogoHelper::logoDataUri();

        $totalExpenses = $statement->totalExpenses;

        $expenseBreakdown = array_map(
            fn (array $row): array => [
                'category' => $row['category'],
                'total'    => $row['total'],
                'pct'      => $totalExpenses > 0
                    ? round(($row['total'] / $totalExpenses) * 100, 1)
                    : 0.0,
            ],
            $statement->expenseBreakdown,
        );

        return Pdf::loadView('exports.income-statement-report', [
            'statement'        => $statement,
            'from'             => $from,
            'to'               => $to,
            'therapistName'    => $therapistName,
            'generatedAt'      => Carbon::now()->format('M d, Y'),
            'logoDataUri'      => $logoDataUri,
            'currency'         => $currency,
            'lbpRate'          => $lbpRate,
            'formatter'        => CurrencyFormatter::class,
            'expenseBreakdown' => $expenseBreakdown,
        ])->setPaper('A4', 'portrait');
    }
}
