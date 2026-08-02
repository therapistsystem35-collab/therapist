<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Exercises;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;

final class ExerciseCountTool implements IAiTool
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
    ) {}

    public function name(): string
    {
        return 'exerciseCount';
    }

    public function description(): string
    {
        return 'Count exercises in your library.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => (object) [],
        ];
    }

    public function execute(array $args, ToolExecutionContext $ctx): array
    {
        try {
            ToolAuth::assertActivePhysio($ctx->therapistId);
        } catch (ToolAuthorizationException) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $stats = $this->exerciseRepository->physioLibraryStats($ctx->therapistId);

        return ToolPayloadRedactor::redact([
            'total' => (int) ($stats['total'] ?? 0),
            'default_library' => (int) ($stats['defaultLibrary'] ?? 0),
            'my_custom' => (int) ($stats['myCustom'] ?? 0),
            'my_active' => (int) ($stats['myActive'] ?? 0),
            'my_inactive' => (int) ($stats['myInactive'] ?? 0),
        ], ['total', 'default_library', 'my_custom', 'my_active', 'my_inactive']);
    }
}
