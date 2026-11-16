<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Export\ExportBinary;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkActionData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Exports\TherapistLeadsExport;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadAudit;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadBulkGuard;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The selected leads as an .xlsx file. Stream it with ExportResponse::stream().
 */
final class ExportTherapistLeadsAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @throws InvalidTherapistLeadDataException
     */
    public function execute(TherapistLeadBulkActionData $data): ExportBinary
    {
        TherapistLeadBulkGuard::check($data->leadIds);

        $leads = $this->repository->findMany($data->leadIds);

        $binary = new ExportBinary(
            contents: Excel::raw(new TherapistLeadsExport($leads), ExcelFormat::XLSX),
            fileName: 'theralink-leads-'.now()->format('Y-m-d').'.xlsx',
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );

        $this->auditLogService->log(
            TherapistLeadAudit::EXPORTED,
            null,
            $data->actorId,
            [],
            [
                'ids' => $leads->map(static fn ($lead): int => (int) $lead->id)->values()->all(),
                'count' => $leads->count(),
                'format' => 'xlsx',
            ],
            TherapistLeadAudit::ENTITY_TYPE,
            null,
        );

        return $binary;
    }
}
