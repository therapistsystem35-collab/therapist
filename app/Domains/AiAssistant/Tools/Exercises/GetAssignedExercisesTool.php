<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Exercises;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ClampToolLimit;
use App\Domains\AiAssistant\Support\ResolveOwnedCase;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;

final class GetAssignedExercisesTool implements IAiTool
{
    public function __construct(
        private readonly ResolveOwnedCase $resolveOwnedCase,
        private readonly ISessionService $sessionService,
        private readonly ISessionExerciseService $sessionExerciseService,
    ) {}

    public function name(): string
    {
        return 'getAssignedExercises';
    }

    public function description(): string
    {
        return 'List exercises assigned in a session or across sessions of a case.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'session_id' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Session id (preferred when known).',
                ],
                'case_id' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Case id when listing across sessions.',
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

        $sessionId = isset($args['session_id']) ? (int) $args['session_id'] : null;
        if ($sessionId !== null && $sessionId <= 0) {
            $sessionId = null;
        }

        $caseId = isset($args['case_id']) ? (int) $args['case_id'] : null;
        if ($caseId !== null && $caseId <= 0) {
            $caseId = null;
        }

        if ($sessionId === null && $caseId === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        if ($sessionId !== null) {
            $session = $this->sessionService->findById($sessionId);
            if ($session === null) {
                return ['error' => 'not_found_or_forbidden'];
            }

            $case = $this->resolveOwnedCase->find((int) $session->injury_id, $ctx->therapistId);
            if ($case === null) {
                return ['error' => 'not_found_or_forbidden'];
            }

            $exercises = $this->mapSessionExercises(
                $this->sessionExerciseService->listForSession($sessionId),
                $sessionId,
            );

            return ToolPayloadRedactor::redact([
                'exercises' => array_slice($exercises, 0, $limit),
            ], ['exercises']);
        }

        $case = $this->resolveOwnedCase->find($caseId, $ctx->therapistId);
        if ($case === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $exercises = [];
        /** @var WorkoutSession $session */
        foreach ($this->sessionService->listForCase($caseId) as $session) {
            $mapped = $this->mapSessionExercises(
                $this->sessionExerciseService->listForSession((int) $session->id),
                (int) $session->id,
            );

            foreach ($mapped as $row) {
                $exercises[] = $row;
                if (count($exercises) >= $limit) {
                    break 2;
                }
            }
        }

        return ToolPayloadRedactor::redact([
            'exercises' => $exercises,
        ], ['exercises']);
    }

    /**
     * @param  iterable<int, SessionExercise>  $rows
     * @return list<array{session_id: int, exercise_id: int, name: string|null, sets: int|null, reps: int|null}>
     */
    private function mapSessionExercises(iterable $rows, int $sessionId): array
    {
        $mapped = [];

        foreach ($rows as $row) {
            $mapped[] = [
                'session_id' => $sessionId,
                'exercise_id' => (int) $row->exercise_id,
                'name' => $row->exercise?->name,
                'sets' => $row->sets,
                'reps' => $row->reps,
            ];
        }

        return $mapped;
    }
}
