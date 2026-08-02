<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Enums;

enum ToolProfile: string
{
    case Basic = 'basic';
    case Detailed = 'detailed';
}
