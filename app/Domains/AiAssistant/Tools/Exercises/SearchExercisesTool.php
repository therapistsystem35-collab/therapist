<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Exercises;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ClampToolLimit;
use App\Domains\AiAssistant\Support\IsBrowseSearchQuery;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Exercises\DTO\ExerciseLibraryQueryData;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;

final class SearchExercisesTool implements IAiTool
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
    ) {}

    public function name(): string
    {
        return 'searchExercises';
    }

    public function description(): string
    {
        return 'Find or browse exercises by name or body area; omit query to list recent ones.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'query' => [
                    'type' => ['string', 'null'],
                    'description' => 'Optional search text for exercise name. Omit, empty, or all/* to browse.',
                ],
                'body_area' => [
                    'type' => ['string', 'null'],
                    'description' => 'Optional body area filter.',
                ],
                'difficulty' => [
                    'type' => ['string', 'null'],
                    'description' => 'Optional difficulty filter.',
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

        $rawQuery = isset($args['query']) ? trim((string) $args['query']) : '';
        $query = IsBrowseSearchQuery::matches($rawQuery) ? '' : $rawQuery;
        $bodyArea = isset($args['body_area']) ? trim((string) $args['body_area']) : '';
        $difficulty = isset($args['difficulty']) ? trim((string) $args['difficulty']) : '';
        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        $page = $this->exerciseRepository->paginateForPhysioTherapist(
            $ctx->therapistId,
            new ExerciseLibraryQueryData(
                page: 1,
                perPage: $limit,
                search: $query,
                bodyArea: $bodyArea,
                difficulty: $difficulty,
            ),
        );

        $exercises = collect($page->items())
            ->map(fn (Exercise $exercise): array => [
                'id' => (int) $exercise->id,
                'name' => (string) $exercise->name,
                'body_area' => $exercise->body_area,
                'difficulty' => $exercise->difficulety_klevel,
                'is_default' => (bool) $exercise->is_default,
            ])
            ->values()
            ->all();

        return ToolPayloadRedactor::redact([
            'exercises' => $exercises,
            'total' => (int) $page->total(),
            'returned' => count($exercises),
        ], ['exercises', 'total', 'returned']);
    }
}
