<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Tools\Templates;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ClampToolLimit;
use App\Domains\AiAssistant\Support\ToolAuth;
use App\Domains\AiAssistant\Support\ToolAuthorizationException;
use App\Domains\AiAssistant\Support\ToolPayloadRedactor;
use App\Domains\Templates\Interface\Services\ITemplateService;
use App\Domains\Templates\Models\Template;

final class ListTemplatesTool implements IAiTool
{
    public function __construct(
        private readonly ITemplateService $templateService,
    ) {}

    public function name(): string
    {
        return 'listTemplates';
    }

    public function description(): string
    {
        return 'List your clinical form templates.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'limit' => [
                    'type' => ['integer', 'null'],
                    'description' => 'Max templates (1–20). Defaults to 10.',
                ],
            ],
        ];
    }

    public function execute(array $args, ToolExecutionContext $ctx): array
    {
        try {
            ToolAuth::assertActivePhysio($ctx->therapistId);
        } catch (ToolAuthorizationException) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $limit = ClampToolLimit::clamp($args['limit'] ?? null);

        $templates = $this->templateService
            ->listVisibleToTherapist($ctx->therapistId)
            ->take($limit)
            ->map(static function (Template $template): array {
                $type = $template->type;

                return [
                    'id' => (int) $template->id,
                    'name' => (string) $template->name,
                    'is_default' => (bool) $template->is_default,
                    'type' => $type instanceof \BackedEnum ? $type->value : (string) $type,
                    'applies_to_case' => (bool) $template->applies_to_case,
                    'applies_to_session' => (bool) $template->applies_to_session,
                ];
            })
            ->values()
            ->all();

        return ToolPayloadRedactor::redact([
            'templates' => $templates,
            'count' => count($templates),
        ], ['templates', 'count']);
    }
}
