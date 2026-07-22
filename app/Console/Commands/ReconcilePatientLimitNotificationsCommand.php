<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Therapists\Services\PatientLimitNotificationService;
use Illuminate\Console\Command;

final class ReconcilePatientLimitNotificationsCommand extends Command
{
    protected $signature = 'theralink:reconcile-patient-limit-notifications';

    protected $description = 'Send one-time in-app alerts to therapists already at or over their patient limit.';

    public function __construct(
        private readonly PatientLimitNotificationService $patientLimitNotificationService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $notified = $this->patientLimitNotificationService->reconcileAlreadyAtOrOverLimit();

        $this->info("Sent {$notified} patient limit notification(s).");

        return self::SUCCESS;
    }
}
