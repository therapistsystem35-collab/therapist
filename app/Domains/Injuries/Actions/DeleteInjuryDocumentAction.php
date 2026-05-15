<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Models\InjuryDocument;

class DeleteInjuryDocumentAction
{
    public function __construct(
        private readonly IInjuryDocumentService $service,
    ) {}

    public function execute(InjuryDocument $document): void
    {
        $this->service->delete($document);
    }
}
