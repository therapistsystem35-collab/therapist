<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\SaveFormEntryAnswerData;
use App\Domains\Templates\Services\FormEntryService;
use App\Domains\Templates\Models\FormAnswer;

class SaveFormEntryAnswerAction
{
    public function __construct(
        private readonly FormEntryService $formEntryService,
    ) {}

    public function execute(SaveFormEntryAnswerData $data): FormAnswer
    {
        return $this->formEntryService->saveAnswer($data);
    }
}
