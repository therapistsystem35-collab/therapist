<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Auth\Actions\ClearStaleDeviceFingerprintSessionsAction;
use Illuminate\Console\Command;

final class ClearStaleDeviceFingerprintSessionsCommand extends Command
{
    protected $signature = 'theralink:clear-stale-device-sessions';

    protected $description = 'Clear device_fingerprints.session_id when the session store no longer holds that session (idle expiry cleanup).';

    public function handle(ClearStaleDeviceFingerprintSessionsAction $action): int
    {
        $cleared = $action->execute();

        $this->info("Cleared {$cleared} stale device session fingerprint(s).");

        return self::SUCCESS;
    }
}
