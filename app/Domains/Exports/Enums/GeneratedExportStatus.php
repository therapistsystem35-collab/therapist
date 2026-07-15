<?php

declare(strict_types=1);

namespace App\Domains\Exports\Enums;

enum GeneratedExportStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
    case Expired = 'expired';
}
