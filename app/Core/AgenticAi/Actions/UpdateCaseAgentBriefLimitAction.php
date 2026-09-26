<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\DTO\UpdateCaseAgentBriefLimitData;
use App\Core\AgenticAi\Events\CaseAgentBriefLimitUpdated;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitBelowUsageException;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Repositories\CaseAgentBriefLimitRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class UpdateCaseAgentBriefLimitAction
{
    public function __construct(
        private readonly CaseAgentBriefLimitRepository $limitRepository,
        private readonly CaseAgentBriefUsageRepository $usageRepository,
    ) {}

    public function execute(UpdateCaseAgentBriefLimitData $data): CaseAgentBriefLimit
    {
        $limit = $this->limitRepository->find($data->limitId);

        if ($limit === null) {
            throw new ModelNotFoundException;
        }

        $used = $this->usageRepository->usedCount((int) $limit->therapist_id);
        $floor = max(1, $used);

        if ($data->requestLimit < $floor || $data->requestLimit > CaseAgentBriefLimit::MAX_LIMIT) {
            throw new CaseAgentBriefLimitBelowUsageException($used);
        }

        $limit = $this->limitRepository->updateLimit($limit, $data->requestLimit);

        CaseAgentBriefLimitUpdated::dispatch(
            (int) $limit->id,
            (int) $limit->therapist_id,
            (int) $limit->request_limit,
            $limit->status->value,
            $data->actorId,
        );

        return $limit;
    }
}
