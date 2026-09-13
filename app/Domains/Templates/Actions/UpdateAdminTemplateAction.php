<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\UpdateAdminTemplateData;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Support\NameCasing;

class UpdateAdminTemplateAction
{
    public function __construct(
        private readonly TemplateService $templateService,
    ) {}

    public function execute(UpdateAdminTemplateData $data): Template
    {
        $data = new UpdateAdminTemplateData(
            templateId: $data->templateId,
            userId: $data->userId,
            name: NameCasing::format($data->name) ?? $data->name,
            description: $data->description,
            type: $data->type,
            appliesToCase: $data->appliesToCase,
            appliesToSession: $data->appliesToSession,
            isDefault: $data->isDefault,
        );

        return $this->templateService->updateAdminTemplate($data);
    }
}
