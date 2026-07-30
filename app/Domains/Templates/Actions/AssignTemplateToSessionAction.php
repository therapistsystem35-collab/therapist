<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\AssignTemplateToSessionData;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Models\FormEntry;

class AssignTemplateToSessionAction
{
    public function __construct(
        private readonly IFormEntryService $formEntryService,
    ) {}

    public function execute(AssignTemplateToSessionData $data): FormEntry
    {
        return $this->formEntryService->assignToSession($data);
    }
}
