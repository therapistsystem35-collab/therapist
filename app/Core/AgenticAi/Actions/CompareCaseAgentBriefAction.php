<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\DTO\CaseAgentBriefDiffResult;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Services\CaseAgentContextDiffService;

final class CompareCaseAgentBriefAction
{
    public function __construct(
        private readonly LoadCaseAgentContextAction $loadCaseAgentContextAction,
        private readonly CaseAgentContextDiffService $diffService,
    ) {}

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function execute(LoadCaseAgentContextData $data, array $snapshot): CaseAgentBriefDiffResult
    {
        if ($snapshot === []) {
            return new CaseAgentBriefDiffResult(hasSnapshot: false, groups: []);
        }

        $live = $this->loadCaseAgentContextAction->execute($data);

        return new CaseAgentBriefDiffResult(
            hasSnapshot: true,
            groups: $this->diffService->groupedChanges($this->diffService->diff($snapshot, $live)),
        );
    }
}
