<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;

class UpdateCustomTemplateAction
{
    public function __construct(
        private readonly ITemplateService $templateService,
    ) {}

    public function execute(UpdateCustomTemplateData $data): Template
    {
        return $this->templateService->updateCustomTemplate($data);
    }
}
