<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Patients;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ClampToolLimit;
use App\Domains\AiAssistant\Support\IsBrowseSearchQuery;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Collection;

final class SearchPatientsTool implements IAiTool
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
        private readonly ResolveOwnedPatient $resolveOwnedPatient,
    ) {}

    public function name(): string
    {
        return 'searchPatients';
    }

    public function description(): string
    {
        return 'Find patients by name or file number; omit query (or use all) to browse the caseload.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'query' => [
                    'type' => ['string', 'null'],
                    'description' => 'Name or file number (e.g. P-0001). Omit or use all/* to list patients.',
                ],
                'status' => [
                    'type' => ['string', 'null'],
                    'enum' => ['active', 'inactive', null],
                    'description' => 'Optional: active or inactive.',
                ],
                'limit' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Max results (1–20). Defaults to 10.',
                ],
            ],
        ];
    }

    public function execute(array $args, ToolExecutionContext $ctx): array
    {
        try {
            ToolAuth::assertActivePhysio($ctx->therapistId);
        } catch (ToolAuthorizationException) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $query = isset($args['query']) ? trim((string) $args['query']) : '';
        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        $status = $args['status'] ?? null;
        if ($status === '' || $status === null) {
            $status = null;
        } else {
            $status = (string) $status;
            if (! in_array($status, ['active', 'inactive'], true)) {
                $status = null;
            }
        }

        $source = IsBrowseSearchQuery::matches($query)
            ? $this->patientRepository->listOwnedForPicker($ctx->therapistId, $limit)
            : $this->searchByNameOrFileNo($ctx->therapistId, $query, $limit);

        $patients = $source
            ->map(function (Patient $patient) use ($status): ?array {
                $isActive = (bool) $patient->is_active;
                $patientStatus = $isActive ? 'active' : 'inactive';

                if ($status !== null && $patientStatus !== $status) {
                    return null;
                }

                return [
                    'id' => (int) $patient->id,
                    'name' => $patient->fullName(),
                    'file_no' => $patient->file_no,
                    'status' => $patientStatus,
                ];
            })
            ->filter()
            ->values()
            ->take($limit)
            ->values()
            ->all();

        return ToolPayloadRedactor::redact([
            'patients' => $patients,
        ], ['patients']);
    }

    /**
     * @return Collection<int, Patient>
     */
    private function searchByNameOrFileNo(int $therapistId, string $query, int $limit): Collection
    {
        $byFile = collect();
        $exact = $this->resolveOwnedPatient->find($therapistId, null, $query);

        if ($exact !== null) {
            $byFile = collect([$exact]);
        }

        $byName = $query === ''
            ? collect()
            : $this->patientRepository->searchForTherapist($therapistId, $query, $limit);

        return $byFile
            ->concat($byName)
            ->unique(fn (Patient $patient): int => (int) $patient->id)
            ->values();
    }
}
