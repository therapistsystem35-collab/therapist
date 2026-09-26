<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

/**
 * Hard caps for admin multi-row exports (queue worker memory / time).
 */
final class AdminExportLimits
{
    public const int MAX_ROWS = 10_000;
}
