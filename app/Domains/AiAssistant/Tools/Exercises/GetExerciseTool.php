<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Exercises;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Policies\ExercisePolicy;
use App\Domains\Users\Models\User;

final class GetExerciseTool implements IAiTool
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
        private readonly ExercisePolicy $exercisePolicy,
    ) {}

    public function name(): string
    {
        return 'getExercise';
    }

    public function description(): string
    {
        return 'Show details for one exercise from your library or the shared defaults.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['exercise_id'],
            'properties' => [
                'exercise_id' => [
                    'type' => 'integer',
                    'description' => 'Exercise id.',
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

        $exerciseId = isset($args['exercise_id']) ? (int) $args['exercise_id'] : 0;
        if ($exerciseId <= 0) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $user = auth()->user();
        if (! $user instanceof User) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $exercise = $this->exerciseRepository->findById($exerciseId);
        if ($exercise === null || ! $this->exercisePolicy->view($user, $exercise)) {
            return ['error' => 'not_found_or_forbidden'];
        }

        return ToolPayloadRedactor::redact([
            'id' => (int) $exercise->id,
            'name' => (string) $exercise->name,
            'body_area' => $exercise->body_area,
            'difficulty' => $exercise->difficulety_klevel,
            'description' => $exercise->desc,
            'is_default' => (bool) $exercise->is_default,
        ], ['id', 'name', 'body_area', 'difficulty', 'description', 'is_default']);
    }
}
