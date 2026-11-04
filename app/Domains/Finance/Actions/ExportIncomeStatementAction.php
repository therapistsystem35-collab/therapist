<?php

declare(strict_types=1);

namespace App\Domains\Finance\Actions;

use App\Core\Export\ExportLogoHelper;
use App\Core\Pdf\PdfRenderer;
use App\Domains\Finance\DTO\IncomeStatementData;
use App\Domains\Finance\Support\CurrencyFormatter;
use Carbon\Carbon;

class ExportIncomeStatementAction
{
    public function __construct(
        private readonly PdfRenderer $pdfRenderer,
    ) {}

    /**
     * The income statement as PDF bytes (resources/js/print/IncomeStatementReport.tsx), in English.
     * Authorization is the caller's responsibility.
     */
    public function execute(
        IncomeStatementData $statement,
        Carbon $from,
        Carbon $to,
        string $therapistName,
        string $currency,
        float $lbpRate = 90000.0,
    ): string {
        $money = static fn (float $amount): string => CurrencyFormatter::format($amount, $currency, $lbpRate);
        $signed = static fn (float $amount, string $value): array => ['value' => $value, 'positive' => $amount >= 0];
        $generatedAt = Carbon::now()->format('M d, Y');
        $totalExpenses = $statement->totalExpenses;

        return $this->pdfRenderer->render('income-statement-report', [
            'logo' => ExportLogoHelper::logoDataUri(),
            'therapistName' => $therapistName,
            'period' => $from->format('M d, Y').' – '.$to->format('M d, Y'),
            'generatedAt' => $generatedAt,
            'footer' => __('print.income_statement.footer', ['date' => $generatedAt], 'en'),
            'summary' => [
                'revenue' => $money($statement->totalRevenue),
                'expenses' => $money($statement->totalExpenses),
                'net' => $signed($statement->netProfit, $money($statement->netProfit)),
                'margin' => $signed($statement->marginPercent, number_format($statement->marginPercent, 1).'%'),
            ],
            'expenses' => array_map(static fn (array $row): array => [
                'category' => (string) $row['category'],
                'amount' => $money((float) $row['total']),
                'share' => number_format($totalExpenses > 0 ? round(((float) $row['total'] / $totalExpenses) * 100, 1) : 0.0, 1).'%',
            ], $statement->expenseBreakdown),
            'periods' => array_map(static function (array $row) use ($money, $signed): array {
                $net = (float) $row['income'] - (float) $row['expense'];

                return [
                    'label' => (string) $row['label'],
                    'revenue' => $money((float) $row['income']),
                    'expenses' => $money((float) $row['expense']),
                    'net' => $signed($net, $money($net)),
                ];
            }, $statement->series),
        ], 'en');
    }
}
