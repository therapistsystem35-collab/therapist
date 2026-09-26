<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Enums;

enum CaseAgentBriefStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
    case Archived = 'archived';
    case Discarded = 'discarded';
}
