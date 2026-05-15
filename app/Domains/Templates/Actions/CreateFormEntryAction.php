<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\CreateFormEntryData;
use App\Domains\Templates\Interface\Services\IFormEntryService;
use App\Domains\Templates\Models\FormEntry;

class CreateFormEntryAction
{
    public function __construct(
        private readonly IFormEntryService $formEntryService,
    ) {}

    public function execute(CreateFormEntryData $data): FormEntry
    {
        return $this->formEntryService->createEntry($data);
    }
}
