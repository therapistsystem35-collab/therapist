<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Enums;

enum ToolDomainRouteSource: string
{
    case Rules = 'rules';
    case Llm = 'llm';
    case Fallback = 'fallback';
}
