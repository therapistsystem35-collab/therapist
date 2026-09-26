<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;
use App\Core\AgenticAi\Events\CaseAgentBriefLimitUpdated;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Repositories\CaseAgentBriefLimitRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class ToggleCaseAgentBriefLimitStatusAction
{
    public function __construct(
        private readonly CaseAgentBriefLimitRepository $limitRepository,
    ) {}

    public function execute(int $limitId, int $actorId): CaseAgentBriefLimit
    {
        $limit = $this->limitRepository->find($limitId);

        if ($limit === null) {
            throw new ModelNotFoundException;
        }

        $next = $limit->status === CaseAgentBriefLimitStatus::Active
            ? CaseAgentBriefLimitStatus::Inactive
            : CaseAgentBriefLimitStatus::Active;

        $limit = $this->limitRepository->updateStatus($limit, $next);

        CaseAgentBriefLimitUpdated::dispatch(
            (int) $limit->id,
            (int) $limit->therapist_id,
            (int) $limit->request_limit,
            $limit->status->value,
            $actorId,
        );

        return $limit;
    }
}
