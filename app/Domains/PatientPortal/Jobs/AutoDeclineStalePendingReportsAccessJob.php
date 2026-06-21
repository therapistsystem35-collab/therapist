<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Jobs;

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AutoDeclineStalePendingReportsAccessJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const STALE_AFTER_DAYS = 7;

    public function handle(): void
    {
        $stale = Patient::query()
            ->where('reports_access_status', PatientReportsAccessStatus::Pending->value)
            ->whereNotNull('pending_since')
            ->where('pending_since', '<', now()->subDays(self::STALE_AFTER_DAYS))
            ->get();

        foreach ($stale as $patient) {
            $patient->forceFill([
                'reports_access_status' => PatientReportsAccessStatus::Declined->value,
            ])->save();

            AuditLog::create([
                'user_id' => null,
                'action' => 'patient.reports_access_auto_declined',
                'entity_type' => Patient::class,
                'entity_id' => $patient->id,
                'old_values' => ['reports_access_status' => PatientReportsAccessStatus::Pending->value],
                'new_values' => ['reports_access_status' => PatientReportsAccessStatus::Declined->value],
                'ip_address' => null,
                'user_agent' => null,
            ]);
        }
    }
}
