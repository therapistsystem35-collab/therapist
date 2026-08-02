<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Enums;

enum CopilotResponseStrategy: string
{
    case Direct = 'direct';
    case Llm = 'llm';
}
