<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Enums;

enum CaseAgentBriefRequestStatus: string
{
    case Success = 'success';
    case Failed = 'failed';
}
