<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Finance\Actions\ExportIncomeStatementAction;
use App\Domains\Finance\Interface\Services\ITransactionService;
use Carbon\Carbon;

final class PhysioIncomeStatementPdfGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly ExportIncomeStatementAction $exportAction,
        private readonly ITransactionService $transactionService,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::PhysioIncomeStatementPdf;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];
        $from = Carbon::parse((string) $payload['from'])->startOfDay();
        $to = Carbon::parse((string) $payload['to'])->endOfDay();
        $therapistId = (int) ($payload['therapistId'] ?? 0);
        $bucket = (string) ($payload['bucket'] ?? 'month');

        $statement = $this->transactionService->getStatementForPeriod($therapistId, $from, $to, $bucket);

        $pdf = $this->exportAction->execute(
            statement: $statement,
            from: $from,
            to: $to,
            therapistName: (string) ($payload['therapistName'] ?? ''),
            currency: (string) ($payload['currency'] ?? 'USD'),
            lbpRate: (float) ($payload['lbpRate'] ?? 90000.0),
        );

        return new GeneratedExportBinary(
            contents: $pdf->output(),
            fileName: 'income-statement-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
