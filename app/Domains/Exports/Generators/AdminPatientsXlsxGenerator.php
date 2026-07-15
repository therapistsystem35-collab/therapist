<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Exports\AdminPatientsExport;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;

final class AdminPatientsXlsxGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly IAdminPatientRepository $repository,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::AdminPatientsXlsx;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];

        return (new AdminPatientsExport(
            new AdminPatientFilterData(
                search: $payload['search'] ?? null,
                therapistSearch: $payload['therapistSearch'] ?? null,
                statusFilter: $payload['statusFilter'] ?? null,
            ),
            $this->repository,
        ))->generate();
    }
}
