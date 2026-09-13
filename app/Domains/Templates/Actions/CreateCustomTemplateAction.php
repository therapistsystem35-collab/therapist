<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\DTO\CreateCustomTemplateData;
use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Support\NameCasing;

class CreateCustomTemplateAction
{
    public function __construct(
        private readonly TemplateService $templateService,
    ) {}

    public function execute(CreateCustomTemplateData $data): Template
    {
        $data = new CreateCustomTemplateData(
            therapistId: $data->therapistId,
            name: NameCasing::format($data->name) ?? $data->name,
            description: $data->description,
            appliesToCase: $data->appliesToCase,
            appliesToSession: $data->appliesToSession,
            fields: $data->fields,
        );

        return $this->templateService->createCustomTemplate($data);
    }
}
