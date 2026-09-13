<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Models\FormEntry;

class UnassignTemplateAssignmentAction
{
    public function __construct(
        private readonly FormEntryService $formEntryService,
    ) {}

    public function execute(int $entryId, int $therapistUserId): FormEntry
    {
        return $this->formEntryService->setAssignmentActive($entryId, $therapistUserId, false);
    }
}
