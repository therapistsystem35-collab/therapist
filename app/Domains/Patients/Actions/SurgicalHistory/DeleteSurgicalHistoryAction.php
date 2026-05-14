<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\SurgicalHistory;

use App\Domains\Patients\Interface\Services\ISurgicalHistoryService;
use App\Domains\Patients\Models\SurgicalHistory;

class DeleteSurgicalHistoryAction
{
    public function __construct(
        private readonly ISurgicalHistoryService $surgicalHistoryService,
    ) {}

    public function execute(SurgicalHistory $surgicalHistory): void
    {
        $this->surgicalHistoryService->delete($surgicalHistory);
    }
}
