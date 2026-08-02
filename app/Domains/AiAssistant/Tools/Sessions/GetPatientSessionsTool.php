<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Sessions;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ResolveOwnedPatient;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;
use Carbon\CarbonInterface;

final class GetPatientSessionsTool implements IAiTool
{
    public function __construct(
        private readonly ResolveOwnedPatient $resolveOwnedPatient,
        private readonly IInjuryService $injuryService,
        private readonly ISessionService $sessionService,
    ) {}

    public function name(): string
    {
        return 'getPatientSessions';
    }

    public function description(): string
    {
        return 'List sessions for a specific patient case, newest first.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['patient_id', 'case_id'],
            'properties' => [
                'patient_id' => [
                    'type' => 'integer',
                    'description' => 'Patient id from a previous search or patient summary.',
                ],
                'case_id' => [
                    'type' => 'integer',
                    'description' => 'Case id.',
                ],
                'limit' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Max sessions (1–20). Defaults to 10.',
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

        $patientId = isset($args['patient_id']) ? (int) $args['patient_id'] : 0;
        $caseId = isset($args['case_id']) ? (int) $args['case_id'] : 0;

        if ($patientId <= 0 || $caseId <= 0) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $patient = $this->resolveOwnedPatient->find(
            $ctx->therapistId,
            $patientId,
            null,
        );

        if ($patient === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $cases = $this->injuryService->listForPatient((int) $patient->user_id, $ctx->therapistId);
        $ownedCase = $cases->first(fn (Injury $case): bool => (int) $case->id === $caseId);

        if ($ownedCase === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $limit = isset($args['limit']) ? (int) $args['limit'] : 10;
        $limit = max(1, min(20, $limit));

        $sessions = $this->sessionService
            ->listForCase($caseId)
            ->take($limit)
            ->map(function (WorkoutSession $session): array {
                $date = $session->session_date instanceof CarbonInterface
                    ? $session->session_date->format('Y-m-d')
                    : (string) $session->session_date;

                return [
                    'id' => (int) $session->id,
                    'date' => $date,
                    'pain_level_before' => $session->pain_level_before,
                    'pain_level_after' => $session->pain_level_after,
                ];
            })
            ->values()
            ->all();

        return ToolPayloadRedactor::redact([
            'case_id' => $caseId,
            'sessions' => $sessions,
        ], ['case_id', 'sessions']);
    }
}
