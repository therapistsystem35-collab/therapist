<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Enums;

enum ToolResultMode: string
{
    case Summary = 'summary';
    case Details = 'details';
}
