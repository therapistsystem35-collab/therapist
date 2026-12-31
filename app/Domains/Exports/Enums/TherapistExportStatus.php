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

    /**
     * Statuses of a request that is still queued or running, which blocks starting another one.
     *
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [self::Pending->value, self::Generating->value];
    }
}
