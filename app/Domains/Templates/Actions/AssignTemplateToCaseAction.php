<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\AssignTemplateToCaseData;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Models\FormEntry;

class AssignTemplateToCaseAction
{
    public function __construct(
        private readonly FormEntryService $formEntryService,
    ) {}

    public function execute(AssignTemplateToCaseData $data): FormEntry
    {
        return $this->formEntryService->assignToCase($data);
    }
}
