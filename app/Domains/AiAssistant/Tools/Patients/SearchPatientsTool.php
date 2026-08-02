<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Patients;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;

final class SearchPatientsTool implements IAiTool
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
    ) {}

    public function name(): string
    {
        return 'searchPatients';
    }

    public function description(): string
    {
        return 'Find patients belonging to the current therapist by name or file number.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['query'],
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'Name or partial name to search in the therapist caseload.',
                ],
                'status' => [
                    'type' => ['string', 'null'],
                    'enum' => ['active', 'inactive', null],
                    'description' => 'Optional caseload filter; active = has open case.',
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
        if ($query === '') {
            return ToolPayloadRedactor::redact(['patients' => []], ['patients']);
        }

        $limit = isset($args['limit']) ? (int) $args['limit'] : 10;
        $limit = max(1, min(20, $limit));

        $status = $args['status'] ?? null;
        if ($status === '' || $status === null) {
            $status = null;
        } else {
            $status = (string) $status;
            if (! in_array($status, ['active', 'inactive'], true)) {
                $status = null;
            }
        }

        $patients = $this->patientRepository
            ->searchForTherapist($ctx->therapistId, $query, $limit)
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
            ->all();

        return ToolPayloadRedactor::redact([
            'patients' => $patients,
        ], ['patients']);
    }
}
