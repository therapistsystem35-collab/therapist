<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;

final class ReconcileStuckReminderClaimsService
{
    public const ACTION_MARK_FAILED_AFTER_DELIVERY = 'reminder.mark_failed_after_delivery';

    public const ACTION_RESOLVED_BY_SWEEP = 'reminder.stuck_claim_resolved_by_sweep';

    public const ACTION_FORCE_CLEARED_BY_SWEEP = 'reminder.stuck_claim_force_cleared_by_sweep';

    public function __construct(
        private readonly AppointmentReminderRepository $repository,
        private readonly AuditLogService $auditLogService,
        private readonly IAppointmentClock $clock,
    ) {}

    /**
     * @return array{found: int, resolved: int, force_cleared: int}
     */
    public function reconcile(): array
    {
        $found = 0;
        $resolved = 0;
        $forceCleared = 0;

        foreach ($this->stuckFailureAudits() as $audit) {
            $appointmentId = (int) ($audit->entity_id ?? 0);
            $claimToken = $this->resolveClaimToken($audit);

            if ($appointmentId <= 0 || $claimToken === '') {
                continue;
            }

            $appointment = AppointmentSchedule::query()->find($appointmentId);

            if (! $this->isStillStuck($appointment, $claimToken)) {
                continue;
            }

            $found++;

            if ($this->repository->markSentIfCurrent($appointmentId, $claimToken, $this->clock->storageNow())) {
                $resolved++;
                $this->auditLogService->log(
                    self::ACTION_RESOLVED_BY_SWEEP,
                    $appointment,
                    null,
                    [],
                    [
                        'appointment_id' => $appointmentId,
                        'claim_token' => $claimToken,
                        'source_audit_id' => (int) $audit->id,
                    ],
                );

                continue;
            }

            $this->repository->clearJobIdIfMatches($appointmentId, $claimToken);
            $forceCleared++;
            $this->auditLogService->log(
                self::ACTION_FORCE_CLEARED_BY_SWEEP,
                $appointment,
                null,
                [],
                [
                    'appointment_id' => $appointmentId,
                    'claim_token' => $claimToken,
                    'source_audit_id' => (int) $audit->id,
                    'note' => 'Delivery may have succeeded; sent state could not be confirmed automatically.',
                ],
            );
        }

        return [
            'found' => $found,
            'resolved' => $resolved,
            'force_cleared' => $forceCleared,
        ];
    }

    /**
     * @return iterable<int, AuditLog>
     */
    private function stuckFailureAudits(): iterable
    {
        $seenAppointments = [];

        $audits = AuditLog::query()
            ->where('action', self::ACTION_MARK_FAILED_AFTER_DELIVERY)
            ->where('entity_type', (new AppointmentSchedule)->getMorphClass())
            ->orderByDesc('id')
            ->get();

        foreach ($audits as $audit) {
            $appointmentId = (int) ($audit->entity_id ?? 0);

            if ($appointmentId <= 0 || isset($seenAppointments[$appointmentId])) {
                continue;
            }

            $seenAppointments[$appointmentId] = true;

            yield $audit;
        }
    }

    private function resolveClaimToken(AuditLog $audit): string
    {
        $values = $audit->new_values ?? [];

        $token = $values['claim_token'] ?? $values['job_id'] ?? null;

        return is_string($token) ? trim($token) : '';
    }

    private function isStillStuck(?AppointmentSchedule $appointment, string $claimToken): bool
    {
        if ($appointment === null) {
            return false;
        }

        return $appointment->status === AppointmentStatus::Scheduled
            && $appointment->patient_id !== null
            && $appointment->reminder_sent_at === null
            && (string) $appointment->reminder_job_id === $claimToken;
    }
}
