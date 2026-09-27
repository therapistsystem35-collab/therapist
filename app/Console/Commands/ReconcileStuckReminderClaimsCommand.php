<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Services\ReconcileStuckReminderClaimsService;
use Illuminate\Console\Command;

final class ReconcileStuckReminderClaimsCommand extends Command
{
    protected $signature = 'theralink:reconcile-stuck-reminder-claims';

    protected $description = 'Resolves appointment reminders stuck after delivery succeeded but mark-sent failed.';

    public function __construct(
        private readonly ReconcileStuckReminderClaimsService $reconcileService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $result = $this->reconcileService->reconcile();

        $this->info(sprintf(
            'Stuck reminder claims: %d found, %d marked sent, %d force-cleared without sent confirmation.',
            $result['found'],
            $result['resolved'],
            $result['force_cleared'],
        ));

        return self::SUCCESS;
    }
}
