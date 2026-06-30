<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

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
        // Base64 encoding is used here (matching ExportAnalyticsReportAction) so that
        // the logo renders reliably in DomPDF regardless of the server file-path context.
        // case-report.blade.php and patient-record.blade.php use public_path() directly
        // instead; both approaches work — this one is consistent with the analytics export.
        $logoDataUri = '';
        $logoPath    = public_path('Images/Logo.png');

        if (is_string($logoPath) && file_exists($logoPath)) {
            $contents = @file_get_contents($logoPath);
            if ($contents !== false) {
                $logoDataUri = 'data:image/png;base64,'.base64_encode($contents);
            }
        }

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
