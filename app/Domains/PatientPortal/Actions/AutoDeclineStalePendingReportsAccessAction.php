<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;

final class AutoDeclineStalePendingReportsAccessAction
{
    public const int STALE_AFTER_DAYS = 7;

    public function execute(): int
    {
        $staleIds = Patient::query()
            ->where('reports_access_status', PatientReportsAccessStatus::Pending->value)
            ->whereNotNull('pending_since')
            ->where('pending_since', '<', now()->subDays(self::STALE_AFTER_DAYS))
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($staleIds === []) {
            return 0;
        }

        $now = now();
        $entityType = (new Patient)->getMorphClass();
        $oldStatus = PatientReportsAccessStatus::Pending->value;
        $newStatus = PatientReportsAccessStatus::Declined->value;

        $auditRows = [];

        foreach ($staleIds as $patientId) {
            $auditRows[] = [
                'user_id' => null,
                'action' => AuditAction::PatientReportsAccessAutoDeclined->value,
                'entity_type' => $entityType,
                'entity_id' => $patientId,
                'old_values' => json_encode(['reports_access_status' => $oldStatus], JSON_THROW_ON_ERROR),
                'new_values' => json_encode(['reports_access_status' => $newStatus], JSON_THROW_ON_ERROR),
                'ip_address' => null,
                'user_agent' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($staleIds, $newStatus, $auditRows): void {
            Patient::query()
                ->whereIn('id', $staleIds)
                ->where('reports_access_status', PatientReportsAccessStatus::Pending->value)
                ->update([
                    'reports_access_status' => $newStatus,
                    'updated_at' => now(),
                ]);

            foreach (array_chunk($auditRows, 500) as $chunk) {
                AuditLog::query()->insert($chunk);
            }
        });

        return count($staleIds);
    }
}
