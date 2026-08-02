<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Patients;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use Carbon\CarbonInterface;

final class GetPatientTool implements IAiTool
{
    public function __construct(
        private readonly ResolveOwnedPatient $resolveOwnedPatient,
    ) {}

    public function name(): string
    {
        return 'getPatient';
    }

    public function description(): string
    {
        return 'Get demographics and contact details for one of your patients by id or file number.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'patient_id' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Patient id from a previous search or patient summary.',
                ],
                'file_no' => [
                    'type' => ['string', 'null'],
                    'description' => 'Patient file number.',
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

        $patientId = isset($args['patient_id']) ? (int) $args['patient_id'] : null;
        if ($patientId !== null && $patientId <= 0) {
            $patientId = null;
        }

        $fileNo = isset($args['file_no']) ? (string) $args['file_no'] : null;

        $patient = $this->resolveOwnedPatient->find(
            $ctx->therapistId,
            $patientId,
            $fileNo,
        );

        if ($patient === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $dob = $patient->user?->date_of_birth;
        $dateOfBirth = $dob instanceof CarbonInterface
            ? $dob->format('j M Y')
            : ($dob !== null ? (string) $dob : null);

        return ToolPayloadRedactor::redact([
            'id' => (int) $patient->id,
            'file_no' => $patient->file_no,
            'name' => $patient->fullName(),
            'phone' => $patient->user?->phone,
            'email' => $patient->user?->email,
            'date_of_birth' => $dateOfBirth,
            'status' => $patient->is_active ? 'Active' : 'Inactive',
        ], ['id', 'file_no', 'name', 'phone', 'email', 'date_of_birth', 'status']);
    }
}
