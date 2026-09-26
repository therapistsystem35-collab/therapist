<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\DTO\CreateCaseAgentBriefLimitData;
use App\Core\AgenticAi\Events\CaseAgentBriefLimitCreated;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Repositories\CaseAgentBriefLimitRepository;
use App\Domains\Users\Models\User;
use InvalidArgumentException;

final class CreateCaseAgentBriefLimitAction
{
    public function __construct(
        private readonly CaseAgentBriefLimitRepository $limitRepository,
    ) {}

    public function execute(CreateCaseAgentBriefLimitData $data): CaseAgentBriefLimit
    {
        $therapist = User::query()->with('therapistProfile')->find($data->therapistUserId);

        if (! $therapist instanceof User || ! $therapist->isPhysioTherapist()) {
            throw new InvalidArgumentException('Select an active therapist.');
        }

        if ($this->limitRepository->existsForTherapist($data->therapistUserId)) {
            throw new InvalidArgumentException('That therapist already has a case brief limit.');
        }

        $requestLimit = $data->requestLimit;

        if ($requestLimit < 1 || $requestLimit > CaseAgentBriefLimit::MAX_LIMIT) {
            throw new InvalidArgumentException('Enter a request limit between 1 and '.CaseAgentBriefLimit::MAX_LIMIT.'.');
        }

        $limit = $this->limitRepository->create($data->therapistUserId, $requestLimit);

        CaseAgentBriefLimitCreated::dispatch(
            (int) $limit->id,
            (int) $limit->therapist_id,
            (int) $limit->request_limit,
            $limit->status->value,
            $data->actorId,
        );

        return $limit;
    }
}
