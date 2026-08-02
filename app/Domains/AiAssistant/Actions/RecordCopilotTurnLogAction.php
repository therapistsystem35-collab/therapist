<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Actions;

use App\Domains\AiAssistant\DTO\RecordCopilotTurnLogData;
use App\Domains\AiAssistant\Interface\Repositories\IAiAssistantTurnLogRepository;
use App\Domains\AiAssistant\Models\AiAssistantTurnLog;
use App\Domains\AiAssistant\Support\AiAssistantDebug;
use Throwable;

final class RecordCopilotTurnLogAction
{
    public function __construct(
        private readonly IAiAssistantTurnLogRepository $repository,
    ) {}

    public function execute(RecordCopilotTurnLogData $data): ?AiAssistantTurnLog
    {
        if ($data->chatSessionId === '' || $data->therapistId <= 0) {
            return null;
        }

        try {
            return $this->repository->create($data);
        } catch (Throwable $e) {
            AiAssistantDebug::step('turn_log.record_failed', [
                'class' => $e::class,
                'message' => $e->getMessage(),
            ]);

            report($e);

            return null;
        }
    }
}
