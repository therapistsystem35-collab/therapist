<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;

class UpdateAdminTemplateAction
{
    public function __construct(
        private readonly ITemplateService $templateService,
    ) {}

    public function execute(UpdateAdminTemplateData $data): Template
    {
        return $this->templateService->updateAdminTemplate($data);
    }
}
