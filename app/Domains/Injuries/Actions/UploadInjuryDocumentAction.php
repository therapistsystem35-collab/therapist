<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\Interface\Services\IInjuryDocumentService;
use App\Domains\Injuries\Models\InjuryDocument;

class UploadInjuryDocumentAction
{
    public function __construct(
        private readonly IInjuryDocumentService $service,
    ) {}

    public function execute(UploadInjuryDocumentData $data): InjuryDocument
    {
        return $this->service->upload($data);
    }
}
