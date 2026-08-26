<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\CreateAdminTemplateData;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Support\NameCasing;

class CreateAdminTemplateAction
{
    public function __construct(
        private readonly ITemplateService $templateService,
    ) {}

    public function execute(CreateAdminTemplateData $data): Template
    {
        $data = new CreateAdminTemplateData(
            userId: $data->userId,
            name: NameCasing::format($data->name) ?? $data->name,
            description: $data->description,
            type: $data->type,
            appliesToCase: $data->appliesToCase,
            appliesToSession: $data->appliesToSession,
            isDefault: $data->isDefault,
            fields: $data->fields,
        );

        return $this->templateService->createAdminTemplate($data);
    }
}
