<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;

class DeleteCustomTemplateAction
{
    public function __construct(
        private readonly ITemplateService $templateService,
    ) {}

    public function execute(Template $template): void
    {
        $this->templateService->deleteCustomTemplate($template);
    }
}
