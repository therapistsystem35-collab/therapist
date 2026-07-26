<?php

declare(strict_types=1);

namespace App\Domains\Exports\Enums;

enum TherapistExportStatus: string
{
    case Pending = 'pending';
    case Generating = 'generating';
    case Ready = 'ready';
    case Failed = 'failed';
    case Expired = 'expired';
}
