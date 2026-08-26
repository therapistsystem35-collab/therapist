<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\UpdateCustomTemplateData;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Support\NameCasing;

class UpdateCustomTemplateAction
{
    public function __construct(
        private readonly ITemplateService $templateService,
    ) {}

    public function execute(UpdateCustomTemplateData $data): Template
    {
        $data = new UpdateCustomTemplateData(
            templateId: $data->templateId,
            therapistId: $data->therapistId,
            name: NameCasing::format($data->name) ?? $data->name,
            description: $data->description,
            appliesToCase: $data->appliesToCase,
            appliesToSession: $data->appliesToSession,
            fields: $data->fields,
        );

        return $this->templateService->updateCustomTemplate($data);
    }
}
