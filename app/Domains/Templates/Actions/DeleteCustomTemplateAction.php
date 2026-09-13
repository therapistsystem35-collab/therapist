<?php

declare(strict_types=1);

namespace App\Domains\Templates\Actions;

use App\Domains\Templates\Services\TemplateService;
use App\Domains\Templates\Models\Template;

class DeleteCustomTemplateAction
{
    public function __construct(
        private readonly TemplateService $templateService,
    ) {}

    public function execute(Template $template): void
    {
        $this->templateService->deleteCustomTemplate($template);
    }
}
