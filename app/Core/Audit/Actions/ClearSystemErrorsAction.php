<?php

declare(strict_types=1);

namespace App\Core\Audit\Actions;

use App\Core\Audit\Repositories\SystemErrorRepository;
use Carbon\CarbonInterface;

final class ClearSystemErrorsAction
{
    public function __construct(
        private readonly SystemErrorRepository $systemErrorRepository,
    ) {}

    /**
     * @return int Number of rows deleted
     */
    public function execute(?CarbonInterface $olderThan = null): int
    {
        if ($olderThan !== null) {
            return $this->systemErrorRepository->deleteOlderThan($olderThan);
        }

        return $this->systemErrorRepository->deleteAll();
    }
}
